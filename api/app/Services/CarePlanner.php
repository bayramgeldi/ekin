<?php

namespace App\Services;

use App\Models\Plant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class CarePlanner
{
    public function weather($space): array
    {
        if ($space->indoors) {
            return ['status' => 'indoors', 'note' => 'Outdoor weather is not applied to indoor plants.'];
        }

        return Cache::remember('weather:'.round($space->latitude, 2).':'.round($space->longitude, 2).':'.$space->timezone, 1800, function () use ($space) {
            try {
                $data = Http::timeout(6)->retry(1, 100)->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $space->latitude, 'longitude' => $space->longitude,
                    'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_sum', 'forecast_days' => 3, 'timezone' => $space->timezone,
                ])->throw()->json();

                foreach (['temperature_2m_max', 'temperature_2m_min', 'precipitation_sum'] as $field) {
                    $values = $data['daily'][$field] ?? null;
                    if (! is_array($values) || count($values) < 3 || count(array_filter($values, 'is_numeric')) !== count($values)) {
                        throw new \UnexpectedValueException('Incomplete weather response.');
                    }
                }

                return ['status' => 'live', 'source' => 'Open-Meteo', 'fetched_at' => now()->toIso8601String(), 'daily' => $data['daily']];
            } catch (\Throwable $e) {
                return ['status' => 'unavailable', 'note' => 'Weather unavailable; using the plant baseline.'];
            }
        });
    }

    public function recommendation(Plant $plant): array
    {
        $profile = config('garden.species.'.$plant->species);
        if ($custom = $plant->profile) {
            // An AI-estimated plant keeps its closest catalogue species for lifecycle and seasons, but its own name, tip and watering.
            $profile = ['label' => $custom->label, 'days' => max(1, min(30, (int) $custom->watering_days)), 'tip' => $custom->tip] + $profile;
        }
        $space = $plant->space;
        $weather = $this->weather($space);
        $days = $profile['days'];
        $notes = [$profile['tip']];
        // Every change to the interval is listed so the app can explain why a check falls when it does.
        $factors = [['label' => ($profile['label'] ?? $plant->species).' baseline', 'days' => $days, 'change' => null]];
        if ($space->kind === 'pot' && $space->volume_litres && $space->volume_litres < 5) {
            $days = max(1, $days - 1);
            $notes[] = 'Small pots can dry quickly; check moisture more often.';
            $factors[] = ['label' => 'Small pot (under 5 L) dries faster', 'days' => $days, 'change' => -1];
        }
        $seasons = app(SeasonService::class);
        if ($seasons->isPerennial($plant->species)) {
            // Trees in the ground root deeply and rest in winter, so they need water far less often than the baseline suggests.
            // Plants in small pots keep the baseline because their roots cannot reach further.
            $potted = $space->kind === 'pot' && $space->volume_litres !== null && $space->volume_litres < 40;
            $lifecycle = app(LifecycleService::class);
            if (! $potted && $lifecycle->ageInDays($plant) >= 2 * 365) {
                $before = $days;
                $days = min(30, $days * 2);
                $notes[] = 'Established roots reach deep, so watering is only needed in long dry spells.';
                $factors[] = ['label' => 'Established tree (over two years old) has deep roots', 'days' => $days, 'change' => $days - $before];
            }
            $phase = $seasons->describe($plant, CarbonImmutable::today($space->timezone))['phase']['key'];
            if (! $potted && in_array($phase, ['dormant', 'slow'], true)) {
                $before = $days;
                $days = min(30, $days * ($phase === 'dormant' ? 3 : 2));
                $notes[] = $phase === 'dormant' ? 'It is dormant, so it needs very little water.' : 'Growth is slow in the cool season, so water less.';
                $factors[] = ['label' => $phase === 'dormant' ? 'Dormant season' : 'Slow season', 'days' => $days, 'change' => $days - $before];
            }
        }
        if (! $space->drainage) {
            $notes[] = 'Drainage is missing: prevent standing water before adding more.';
        }
        if ($space->exposure === 'shade') {
            $notes[] = 'Shade can slow drying; check below the soil surface.';
        }
        if ($weather['status'] === 'live') {
            $daily = $weather['daily'];
            if (max($daily['temperature_2m_max']) >= 30) {
                $days = max(1, $days - 1);
                $notes[] = 'Heat is forecast: check for wilting and dry soil.';
                $factors[] = ['label' => 'Hot days in the forecast', 'days' => $days, 'change' => -1];
            }
            if (min($daily['temperature_2m_min']) <= 2) {
                $notes[] = 'Cold conditions are forecast: protect frost-sensitive plants.';
            }
            if (($daily['precipitation_sum'][0] ?? 0) >= 5) {
                $notes[] = 'Rain is forecast: check actual soil moisture before watering. Covered pots may receive no rain.';
            }
        }

        // What the user has told us about this plant's soil comes last: it refines the plan rather than replacing the rules.
        $adjust = (int) $plant->interval_adjust;
        if ($adjust !== 0) {
            $days = max(1, min(30, $days + $adjust));
            $notes[] = $adjust > 0 ? 'Your recent soil checks found it still damp, so checks are spaced out.' : 'Your recent soil checks found it dry, so checks are closer together.';
            $factors[] = ['label' => 'Your soil observations', 'days' => $days, 'change' => $adjust];
        }

        return ['interval_days' => $days, 'instruction' => implode(' ', $notes), 'weather' => $weather, 'factors' => $factors];
    }

    /**
     * Learn from a soil observation made at a check. Wet soil means we are checking too often, so lengthen the interval a day;
     * dry soil twice in a row means it dries faster than the rules assume, so shorten it a day. Damp changes nothing.
     * The adjustment is bounded so one odd week cannot take a schedule far from the rules.
     */
    public function learn(Plant $plant, string $observation): void
    {
        $adjust = (int) $plant->interval_adjust;
        if ($observation === 'wet') {
            $adjust = min(7, $adjust + 1);
        } elseif ($observation === 'dry') {
            $lastTwo = $plant->tasks()->whereNotNull('completed_at')->whereNotNull('observation')->orderByDesc('completed_at')->orderByDesc('id')->limit(2)->pluck('observation');
            if ($lastTwo->count() === 2 && $lastTwo->every(fn ($o) => $o === 'dry')) {
                $adjust = max(-3, $adjust - 1);
            }
        }
        if ($adjust !== (int) $plant->interval_adjust) {
            $plant->forceFill(['interval_adjust' => $adjust])->save();
        }
    }

    /**
     * Create the next soil check. When a previous check is completed, the next one follows its due date so completing
     * early or a little late keeps the rhythm; if that date has already passed, count from now instead.
     */
    public function schedule(Plant $plant, ?\DateTimeInterface $previousDue = null): void
    {
        $care = $this->recommendation($plant);
        $due = $previousDue ? CarbonImmutable::instance($previousDue)->addDays($care['interval_days']) : null;
        if (! $due || $due->lte(now())) {
            $due = CarbonImmutable::now()->addDays($care['interval_days']);
        }
        $plant->tasks()->create(['kind' => 'moisture_check', 'instruction' => $care['instruction'], 'due_at' => $this->atReminderHour($due, $plant->space)]);
    }

    /** Replace the plant's open soil check after its species or growing conditions changed. Completed history is kept. */
    public function reschedule(Plant $plant): void
    {
        $plant->tasks()->whereNull('completed_at')->delete();
        $this->schedule($plant);
    }

    /** Move a due time to the user's preferred local hour in the space's timezone, always into the future (DST-safe). */
    public function atReminderHour(\DateTimeInterface $due, $space): CarbonImmutable
    {
        $hour = (int) ($space->user->reminder_hour ?? 9);
        $local = CarbonImmutable::instance($due)->setTimezone($space->timezone)->setTime($hour, 0);
        while ($local->lte(now())) {
            $local = $local->addDay();
        }

        return $local->utc();
    }
}

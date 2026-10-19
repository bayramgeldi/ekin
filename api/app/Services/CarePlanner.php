<?php

namespace App\Services;

use App\Models\Plant;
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
        $space = $plant->space;
        $weather = $this->weather($space);
        $days = $profile['days'];
        $notes = [$profile['tip']];
        if ($space->kind === 'pot' && $space->volume_litres && $space->volume_litres < 5) {
            $days = max(1, $days - 1);
            $notes[] = 'Small pots can dry quickly; check moisture more often.';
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
            }
            if (min($daily['temperature_2m_min']) <= 2) {
                $notes[] = 'Cold conditions are forecast: protect frost-sensitive plants.';
            }
            if (($daily['precipitation_sum'][0] ?? 0) >= 5) {
                $notes[] = 'Rain is forecast: check actual soil moisture before watering. Covered pots may receive no rain.';
            }
        }

        return ['interval_days' => $days, 'instruction' => implode(' ', $notes), 'weather' => $weather];
    }

    public function schedule(Plant $plant): void
    {
        $care = $this->recommendation($plant);
        $plant->tasks()->create(['kind' => 'moisture_check', 'instruction' => $care['instruction'], 'due_at' => now()->addDays($care['interval_days'])]);
    }
}

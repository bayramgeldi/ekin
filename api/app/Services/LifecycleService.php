<?php

namespace App\Services;

use App\Models\Plant;
use Carbon\CarbonImmutable;

/**
 * Where a plant is in its life: its current stage, how far it is toward harvest and what comes next. Stage timings are general
 * guidance derived from the crop's harvest window. If the user logs the stage they actually see, the timeline re-anchors to
 * that observation, so a slow or fast plant is tracked by what it really does.
 */
class LifecycleService
{
    /** @return list<array{key: string, label: string, summary: string, focus: string, start_day: int}> */
    public function timeline(string $species): array
    {
        $archetype = config("lifecycle.archetypes.$species", 'houseplant');
        $harvest = config("crops.$species.harvest_days.0");
        $end = config("crops.$species.harvest_days.1");
        $stages = [];
        foreach (config("lifecycle.stages.$archetype") as $stage) {
            $start = match (true) {
                isset($stage['start']['d']) => $stage['start']['d'],
                isset($stage['start']['h']) => $harvest !== null ? (int) round($stage['start']['h'] * $harvest) : 0,
                default => $end,
            };
            if ($start === null) {
                continue;
            }
            $stages[] = ['key' => $stage['key'], 'label' => $stage['label'], 'summary' => $stage['summary'], 'focus' => $stage['focus'], 'start_day' => (int) $start];
        }
        usort($stages, fn ($a, $b) => $a['start_day'] <=> $b['start_day']);

        return $stages;
    }

    /** Stage keys a user may report seeing for this species (everything after the first stage). */
    public function reportableStages(string $species): array
    {
        return array_column(array_slice($this->timeline($species), 1), 'key');
    }

    public function describe(Plant $plant, ?CarbonImmutable $asOf = null): array
    {
        $tz = $plant->space?->timezone ?? 'UTC';
        $asOf ??= CarbonImmutable::today($tz);
        $planted = CarbonImmutable::createFromFormat('!Y-m-d', substr((string) $plant->planted_at, 0, 10), $tz);
        $age = max(0, (int) floor($planted->diffInDays($asOf)));
        $timeline = $this->timeline($plant->species);
        $byKey = array_column($timeline, null, 'key');

        $milestone = $plant->relationLoaded('milestones') ? $plant->milestones->first() : $plant->milestones()->first();
        if ($milestone && $milestone->entry_date->toDateString() > $asOf->toDateString()) {
            $milestone = null;
        }
        $effective = $age;
        $basis = 'age';
        if ($milestone && isset($byKey[$milestone->milestone])) {
            $effective = $byKey[$milestone->milestone]['start_day'] + max(0, (int) floor(CarbonImmutable::parse($milestone->entry_date->toDateString(), $tz)->diffInDays($asOf)));
            $basis = 'observation';
        }

        $currentIndex = 0;
        foreach ($timeline as $i => $stage) {
            if ($stage['start_day'] <= $effective) {
                $currentIndex = $i;
            }
        }
        $stages = [];
        foreach ($timeline as $i => $stage) {
            $state = $i < $currentIndex ? 'done' : ($i === $currentIndex ? 'current' : 'upcoming');
            $stages[] = ['key' => $stage['key'], 'label' => $stage['label'], 'start_day' => $stage['start_day'], 'state' => $state,
                'starts_on' => $i > $currentIndex ? $asOf->addDays($stage['start_day'] - $effective)->toDateString() : null];
        }
        $current = $timeline[$currentIndex];
        $next = $timeline[$currentIndex + 1] ?? null;
        $harvestDay = config("crops.{$plant->species}.harvest_days.0");
        $endDay = config("crops.{$plant->species}.harvest_days.1");
        $horizon = $harvestDay ?? config('lifecycle.establishment_days');

        return [
            'plant_id' => $plant->id,
            'species' => $plant->species,
            'age_days' => $age,
            'basis' => $basis,
            'observed' => $milestone ? ['stage' => $milestone->milestone, 'date' => $milestone->entry_date->toDateString()] : null,
            'current' => ['key' => $current['key'], 'label' => $current['label'], 'summary' => $current['summary'], 'focus' => $current['focus']],
            'next' => $next ? ['key' => $next['key'], 'label' => $next['label'], 'in_days' => max(0, $next['start_day'] - $effective), 'date' => $asOf->addDays(max(0, $next['start_day'] - $effective))->toDateString()] : null,
            'progress_percent' => (int) min(100, round($effective / max(1, $horizon) * 100)),
            'progress_toward' => $harvestDay !== null ? 'first harvest' : 'being established',
            'harvest' => $harvestDay === null ? null : [
                'days_to_first' => max(0, $harvestDay - $effective),
                'from' => $asOf->addDays(max(0, $harvestDay - $effective))->toDateString(),
                'to' => $endDay !== null ? $asOf->addDays(max(0, $endDay - $effective))->toDateString() : null,
                'started' => $effective >= $harvestDay,
            ],
            'stages' => $stages,
        ];
    }

    /** A compact version for lists: the stage name, age and progress only. */
    public function summary(Plant $plant): array
    {
        $d = $this->describe($plant);

        return ['key' => $d['current']['key'], 'label' => $d['current']['label'], 'age_days' => $d['age_days'], 'progress_percent' => $d['progress_percent']];
    }
}

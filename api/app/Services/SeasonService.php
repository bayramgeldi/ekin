<?php

namespace App\Services;

use App\Models\Plant;
use App\Models\Space;
use Carbon\CarbonImmutable;

/**
 * The yearly cycle of long-lived plants (fruit trees, vines and berry shrubs): dormant, blossom, fruit growing, harvest and so on.
 * Phases are defined for the Northern Hemisphere; in spaces south of the equator they are shifted by six months. Spaces without
 * coordinates are treated as Northern. General guidance only: real timing varies with climate, altitude and variety.
 */
class SeasonService
{
    public function isPerennial(string $species): bool
    {
        return config("perennials.species.$species") !== null;
    }

    public function hemisphere(?Space $space): string
    {
        return $space && $space->latitude !== null && $space->latitude < 0 ? 'south' : 'north';
    }

    private function shift(int $month, string $hemisphere): int
    {
        return $hemisphere === 'south' ? (($month - 1 + 6) % 12) + 1 : $month;
    }

    /** @return array<string, list<int>> phase => calendar months in this hemisphere */
    public function phaseMonths(string $species, string $hemisphere): array
    {
        $result = [];
        foreach (config("perennials.species.$species.phases", []) as $phase => $months) {
            $result[$phase] = array_map(fn ($m) => $this->shift($m, $hemisphere), $months);
        }

        return $result;
    }

    public function phaseOf(string $species, int $month, string $hemisphere): ?string
    {
        foreach ($this->phaseMonths($species, $hemisphere) as $phase => $months) {
            if (in_array($month, $months, true)) {
                return $phase;
            }
        }

        return null;
    }

    /** The calendar months a yearly task applies to for this species in this hemisphere. */
    public function taskMonths(string $species, string $task, string $hemisphere): array
    {
        $template = config("perennials.tasks.$task");
        if (! $template) {
            return [];
        }
        $months = $this->phaseMonths($species, $hemisphere)[$template['when']['phase']] ?? [];
        if (isset($template['when']['first'])) {
            $months = array_slice($months, 0, $template['when']['first']);
        }
        if (isset($template['when']['last'])) {
            $months = array_slice($months, -$template['when']['last']);
        }

        return array_values($months);
    }

    /** Where the plant is in its year, what comes next and when it can be harvested. Null for plants that are not perennial. */
    public function describe(Plant $plant, CarbonImmutable $asOf): ?array
    {
        $def = config("perennials.species.{$plant->species}");
        if (! $def) {
            return null;
        }
        $hemisphere = $this->hemisphere($plant->space);
        $phase = $this->phaseOf($plant->species, $asOf->month, $hemisphere) ?? 'dormant';
        $meta = config("perennials.phases_meta.$phase");
        $next = null;
        for ($i = 1; $i <= 12; $i++) {
            $month = (($asOf->month - 1 + $i) % 12) + 1;
            $candidate = $this->phaseOf($plant->species, $month, $hemisphere);
            if ($candidate !== $phase) {
                $start = $asOf->startOfMonth()->addMonthsNoOverflow($i);
                $next = ['key' => $candidate, 'label' => config("perennials.phases_meta.$candidate.label"), 'in_days' => (int) floor($asOf->diffInDays($start)), 'date' => $start->toDateString()];
                break;
            }
        }
        $calendar = [];
        foreach (range(1, 12) as $month) {
            $calendar[] = ['month' => $month, 'phase' => $this->phaseOf($plant->species, $month, $hemisphere)];
        }

        return [
            'hemisphere' => $hemisphere,
            'type' => $def['type'],
            'evergreen' => (bool) $def['evergreen'],
            'phase' => ['key' => $phase, 'label' => $meta['label'], 'summary' => $meta['summary'], 'focus' => $meta['focus']],
            'next' => $next,
            'harvest_months' => $this->phaseMonths($plant->species, $hemisphere)['harvest'] ?? [],
            'calendar' => $calendar,
        ];
    }
}

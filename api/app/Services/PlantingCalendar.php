<?php

namespace App\Services;

use App\Models\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Twelve months of "what could I plant here" for one space, built from the same crop screening rules and ten-year climate
 * history as the suggestions feature. Forecast data only applies to the current month; later months rely on climate history.
 */
class PlantingCalendar
{
    private const DIFFICULTY = ['easy' => 0, 'moderate' => 1, 'hard' => 2];

    public function __construct(private SeasonalClimate $climate, private PlantSuggestions $suggestions) {}

    public function forSpace(Space $space): array
    {
        $today = CarbonImmutable::today($space->timezone);
        $key = 'planting-calendar:'.$space->id.':'.($space->updated_at?->timestamp ?? 0).':'.$today->toDateString();

        return Cache::remember($key, 6 * 3600, fn () => $this->build($space, $today));
    }

    private function build(Space $space, CarbonImmutable $today): array
    {
        $context = $this->climate->context($space, $today);
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $date = $i === 0 ? $today : $today->addMonthsNoOverflow($i)->startOfMonth();
            $monthContext = $i === 0 ? $context : ['climate' => $context['climate'], 'forecast' => ['status' => 'not_applicable']];
            $crops = [];
            foreach (config('crops') as $id => $profile) {
                $item = $this->suggestions->assess($id, $profile, $space, $date, $monthContext);
                if ($item['suitability'] === 'unsuitable') {
                    continue;
                }
                $crops[] = ['species' => $id, 'label' => $item['label'], 'difficulty' => $item['difficulty'], 'suitability' => $item['suitability'],
                    'harvest_days' => $item['harvest_days'], 'warning' => $item['warnings'][0] ?? null];
            }
            usort($crops, fn ($a, $b) => [self::DIFFICULTY[$a['difficulty']], $a['suitability'] === 'good_fit' ? 0 : 1, $a['label']]
                <=> [self::DIFFICULTY[$b['difficulty']], $b['suitability'] === 'good_fit' ? 0 : 1, $b['label']]);
            $months[] = ['month' => $date->month, 'year' => $date->year, 'label' => $date->format('F Y'), 'current' => $i === 0, 'crops' => $crops];
        }

        return [
            'space_id' => $space->id,
            'space_name' => $space->name,
            'climate' => ['status' => $context['climate']['status'], 'note' => $context['climate']['note'] ?? null],
            'months' => $months,
        ];
    }
}

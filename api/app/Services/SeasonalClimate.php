<?php

namespace App\Services;

use App\Models\Space;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SeasonalClimate
{
    public function context(Space $space, CarbonImmutable $date): array
    {
        if ($space->indoors) {
            return ['climate' => ['status' => 'indoors', 'note' => 'Ordinary indoor temperatures assumed; no heating or grow lights inferred.'], 'forecast' => ['status' => 'not_applicable']];
        }
        $today = CarbonImmutable::today($space->timezone);
        $lastYear = $today->year - 1;
        $firstYear = $lastYear - 9;
        $key = 'seasonal:v1:'.round($space->latitude, 2).':'.round($space->longitude, 2).':'.$space->timezone.":$firstYear:$lastYear";
        $cached = Cache::get($key);
        $useForecast = $date->betweenIncluded($today, $today->addDays(2));
        $params = ['latitude' => $space->latitude, 'longitude' => $space->longitude, 'timezone' => $space->timezone,
            'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_sum'];
        try {
            $responses = Http::pool(function (Pool $pool) use ($cached, $useForecast, $params, $firstYear, $lastYear) {
                $requests = [];
                if (! $cached) {
                    $requests[] = $pool->as('archive')->connectTimeout(3)->timeout(8)->get('https://archive-api.open-meteo.com/v1/archive', $params + ['models' => 'era5', 'start_date' => "$firstYear-01-01", 'end_date' => "$lastYear-12-31"]);
                }
                if ($useForecast) {
                    $requests[] = $pool->as('forecast')->connectTimeout(3)->timeout(6)->get('https://api.open-meteo.com/v1/forecast', $params + ['forecast_days' => 3]);
                }
                return $requests;
            });
        } catch (\Throwable) {
            $responses = [];
        }
        $climate = $cached ?? ['status' => 'unavailable', 'note' => 'Historical climate unavailable; matches are provisional.'];
        if (! $cached && isset($responses['archive'])) {
            try {
                $months = $this->aggregate($responses['archive']->throw()->json('daily'), $firstYear, $lastYear);
                $climate = ['status' => 'historical', 'source' => 'Open-Meteo ERA5 reanalysis', 'reference_years' => [$firstYear, $lastYear],
                    'fetched_at' => now()->toIso8601String(), 'months' => $months,
                    'note' => 'Ten-year historical patterns, not a forecast or a formal climate normal.'];
                Cache::put($key, $climate, now()->addDays(30));
            } catch (\Throwable) {
                // An incomplete archive must never be presented as climate evidence.
            }
        }
        $forecast = ['status' => $useForecast ? 'unavailable' : 'not_applicable'];
        if ($useForecast && isset($responses['forecast'])) {
            try {
                $daily = $responses['forecast']->throw()->json('daily');
                $this->validateDaily($daily);
                if (count($daily['time']) !== 3 || $daily['time'][0] !== $today->toDateString()) {
                    throw new \UnexpectedValueException('Unexpected forecast dates.');
                }
                $days = [];
                foreach ($daily['time'] as $i => $day) {
                    if ($day >= $date->toDateString()) {
                        $days[] = ['date' => $day, 'min_c' => $daily['temperature_2m_min'][$i], 'max_c' => $daily['temperature_2m_max'][$i], 'rain_mm' => $daily['precipitation_sum'][$i]];
                    }
                }
                $forecast = ['status' => 'live', 'source' => 'Open-Meteo', 'fetched_at' => now()->toIso8601String(), 'days' => $days];
            } catch (\Throwable) {
            }
        }

        return compact('climate', 'forecast');
    }

    private function validateDaily(mixed $daily): void
    {
        if (! is_array($daily) || empty($daily['time']) || ! is_array($daily['time'])) {
            throw new \UnexpectedValueException('Missing daily data.');
        }
        foreach (['temperature_2m_min', 'temperature_2m_max', 'precipitation_sum'] as $field) {
            if (! isset($daily[$field]) || ! is_array($daily[$field]) || count($daily[$field]) !== count($daily['time'])) {
                throw new \UnexpectedValueException('Incomplete daily data.');
            }
            foreach ($daily[$field] as $value) {
                if (! is_numeric($value) || ! is_finite((float) $value)) {
                    throw new \UnexpectedValueException('Invalid daily value.');
                }
            }
        }
        $previous = null;
        foreach ($daily['time'] as $i => $day) {
            if (! is_string($day) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || ($previous !== null && $day <= $previous)
                || $daily['temperature_2m_min'][$i] > $daily['temperature_2m_max'][$i] || $daily['precipitation_sum'][$i] < 0) {
                throw new \UnexpectedValueException('Invalid daily sequence.');
            }
            $previous = $day;
        }
    }

    public function aggregate(mixed $daily, int $firstYear, int $lastYear): array
    {
        $this->validateDaily($daily);
        $expected = CarbonImmutable::create($firstYear, 1, 1)->diffInDays(CarbonImmutable::create($lastYear + 1, 1, 1));
        if (count($daily['time']) !== (int) $expected || $daily['time'][0] !== "$firstYear-01-01" || end($daily['time']) !== "$lastYear-12-31") {
            throw new \UnexpectedValueException('Incomplete reference years.');
        }
        $expectedDay = CarbonImmutable::create($firstYear, 1, 1);
        foreach ($daily['time'] as $day) {
            if ($day !== $expectedDay->toDateString()) { throw new \UnexpectedValueException('Invalid calendar sequence.'); }
            $expectedDay = $expectedDay->addDay();
        }
        $groups = [];
        foreach ($daily['time'] as $i => $day) {
            $m = (int) substr($day, 5, 2);
            $groups[$m]['low'][] = (float) $daily['temperature_2m_min'][$i];
            $groups[$m]['high'][] = (float) $daily['temperature_2m_max'][$i];
            $groups[$m]['rain'][] = (float) $daily['precipitation_sum'][$i];
        }
        $months = [];
        foreach ($groups as $m => $g) {
            sort($g['low']); sort($g['high']);
            $n = count($g['low']);
            $months[$m] = ['mean_c' => round((array_sum($g['low']) + array_sum($g['high'])) / ($n * 2), 1),
                'low_p10_c' => $g['low'][(int) floor(($n - 1) * .1)], 'high_p90_c' => $g['high'][(int) floor(($n - 1) * .9)],
                'frost_frequency' => round(count(array_filter($g['low'], fn ($v) => $v <= 0)) / $n, 3),
                'mean_monthly_rain_mm' => round(array_sum($g['rain']) / 10, 1)];
        }
        return $months;
    }
}

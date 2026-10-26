<?php

namespace App\Filament\Widgets;

use App\Models\AiUsage;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

/** AI uses charged to people per day for the last 30 days. */
class AiUsageChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'AI uses per day, last 30 days';

    protected ?string $maxHeight = '240px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $since = CarbonImmutable::today()->subDays(29);
        $units = AiUsage::query()->where('created_at', '>=', $since)
            ->select(DB::raw('date(created_at) as day'), DB::raw('sum(units) as total'))->groupBy('day')->pluck('total', 'day');
        $labels = [];
        $values = [];
        for ($i = 0; $i < 30; $i++) {
            $day = $since->addDays($i);
            $labels[] = $day->format('d M');
            $values[] = (int) ($units[$day->toDateString()] ?? 0);
        }

        return ['datasets' => [['label' => 'Uses', 'data' => $values, 'backgroundColor' => '#4f8a4b']], 'labels' => $labels];
    }
}

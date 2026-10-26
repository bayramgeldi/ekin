<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

/** New accounts per day for the last 30 days. */
class SignupsChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'New people, last 30 days';

    protected ?string $maxHeight = '240px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $since = CarbonImmutable::today()->subDays(29);
        $counts = User::query()->where('created_at', '>=', $since)
            ->select(DB::raw('date(created_at) as day'), DB::raw('count(*) as total'))->groupBy('day')->pluck('total', 'day');
        $labels = [];
        $values = [];
        for ($i = 0; $i < 30; $i++) {
            $day = $since->addDays($i);
            $labels[] = $day->format('d M');
            $values[] = (int) ($counts[$day->toDateString()] ?? 0);
        }

        return ['datasets' => [['label' => 'Sign-ups', 'data' => $values, 'borderColor' => '#4f8a4b', 'backgroundColor' => 'rgba(79,138,75,0.15)', 'fill' => true, 'tension' => 0.3]], 'labels' => $labels];
    }
}

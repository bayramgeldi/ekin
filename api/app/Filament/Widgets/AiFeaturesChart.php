<?php

namespace App\Filament\Widgets;

use App\Models\AiUsage;
use Filament\Widgets\ChartWidget;

/** Which features use the AI this month. */
class AiFeaturesChart extends ChartWidget
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'AI uses by feature, this month';

    protected ?string $maxHeight = '240px';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $rows = AiUsage::query()->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('feature, sum(units) as total')->groupBy('feature')->orderByDesc('total')->limit(8)->get();
        $palette = ['#4f8a4b', '#9ccf7a', '#2f5d3a', '#e8892b', '#f2c230', '#7b4f9e', '#d9473b', '#8a5a3b'];

        return [
            'datasets' => [['data' => $rows->pluck('total')->map(fn ($v) => (int) $v)->all(), 'backgroundColor' => array_slice($palette, 0, max(1, $rows->count()))]],
            'labels' => $rows->pluck('feature')->map(fn ($f) => preg_replace('#^api/#', '', $f))->all(),
        ];
    }
}

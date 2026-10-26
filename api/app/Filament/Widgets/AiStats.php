<?php

namespace App\Filament\Widgets;

use App\Models\AiUsage;
use App\Models\PlantIcon;
use App\Services\AiClient;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The AI bill in plain numbers: today's provider calls against the daily cap, this month's uses and tokens, and the kill switch. */
class AiStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'AI cost guard';

    protected function getStats(): array
    {
        $cap = (int) config('garden.ai_daily_call_cap');
        $today = AiClient::callsToday();
        $monthStart = now()->startOfMonth();
        $units = (int) AiUsage::where('created_at', '>=', $monthStart)->sum('units');
        $in = (int) AiUsage::where('created_at', '>=', $monthStart)->sum('prompt_tokens');
        $out = (int) AiUsage::where('created_at', '>=', $monthStart)->sum('completion_tokens');
        $share = $cap > 0 ? $today / $cap : 0;

        return [
            Stat::make('Provider calls today', number_format($today).($cap > 0 ? ' / '.number_format($cap) : ''))
                ->description($cap > 0 ? round(100 * $share).'% of the daily cap' : 'no daily cap set')
                ->color($share >= 1 ? 'danger' : ($share >= 0.8 ? 'warning' : 'success')),
            Stat::make('Status', AiClient::switchedOff() ? 'AI is off' : 'AI is on')
                ->description(! config('garden.ai_enabled') ? 'switched off with AI_ENABLED' : (AiClient::switchedOff() ? 'daily cap reached' : config('garden.ai_model')))
                ->color(AiClient::switchedOff() ? 'danger' : 'success'),
            Stat::make('Uses this month', number_format($units))->description('charged to people (photos count '.(int) config('garden.ai_photo_units').')'),
            Stat::make('Tokens this month', number_format($in + $out))->description(number_format($in).' in, '.number_format($out).' out'),
            Stat::make('Plant pictures drawn', number_format(PlantIcon::count()))->description('shared, drawn when first needed'),
        ];
    }
}

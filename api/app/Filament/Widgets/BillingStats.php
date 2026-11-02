<?php

namespace App\Filament\Widgets;

use App\Models\BillingEvent;
use App\Models\User;
use App\Services\RevenueCat;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Subscriptions at a glance: who pays through the store, who renews soon, and whether RevenueCat's notifications are getting through. */
class BillingStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Subscriptions';

    protected function getStats(): array
    {
        $active = User::where('store_pro_until', '>', now());
        $monthly = (clone $active)->where('store_product', 'like', '%month%')->count();
        $yearly = (clone $active)->where(fn ($q) => $q->where('store_product', 'like', '%year%')->orWhere('store_product', 'like', '%annual%'))->count();
        $soon = (clone $active)->where('store_pro_until', '<=', now()->addDays(7))->count();
        $events = BillingEvent::where('created_at', '>=', now()->subDays(7));
        $failed = (clone $events)->where('outcome', 'failed')->count();
        $configured = app(RevenueCat::class)->configured();

        return [
            Stat::make('Store subscribers', number_format((clone $active)->count()))->description($monthly.' monthly, '.$yearly.' yearly')
                ->color((clone $active)->exists() ? 'success' : 'gray'),
            Stat::make('Period ends within 7 days', number_format($soon))->description('renewing, or about to lapse'),
            Stat::make('Notifications in 7 days', number_format((clone $events)->count()))
                ->description($failed > 0 ? $failed.' failed, RevenueCat will retry' : ($configured ? 'all handled' : 'RevenueCat is not set up'))
                ->color($failed > 0 ? 'danger' : ($configured ? 'success' : 'warning')),
        ];
    }
}

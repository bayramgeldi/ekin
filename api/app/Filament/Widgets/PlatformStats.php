<?php

namespace App\Filament\Widgets;

use App\Models\Plant;
use App\Models\Space;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Who is using Ekin: totals, growth, confirmed accounts, Pro, and what they grow. */
class PlatformStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'People and plants';

    protected function getStats(): array
    {
        $users = User::count();
        $week = User::where('created_at', '>=', now()->subDays(7))->count();
        $confirmed = User::where(fn ($q) => $q->whereNotNull('email_verified_at')->orWhereNotNull('firebase_uid'))->count();
        $granted = User::where('plan', 'pro')->where(fn ($q) => $q->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now()))->count();
        $store = User::where('store_pro_until', '>', now())->count();
        $pro = User::where(fn ($q) => $q->where(fn ($g) => $g->where('plan', 'pro')->where(fn ($d) => $d->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now())))->orWhere('store_pro_until', '>', now()))->count();
        $active = User::whereHas('aiUsages', fn ($q) => $q->where('created_at', '>=', now()->subDays(30)))->count();

        return [
            Stat::make('People', number_format($users))->description('+'.$week.' in the last 7 days')->color('success'),
            Stat::make('Apple sign-in', number_format(User::whereNotNull('firebase_uid')->where('firebase_provider', 'apple.com')->count()))
                ->description('accounts linked to Apple'),
            Stat::make('Google sign-in', number_format(User::whereNotNull('firebase_uid')
                ->where(fn ($q) => $q->where('firebase_provider', 'google.com')->orWhereNull('firebase_provider'))->count()))
                ->description('includes older Google accounts'),
            Stat::make('Confirmed accounts', $users ? round(100 * $confirmed / $users).'%' : '0%')->description($confirmed.' of '.$users.' can use AI'),
            Stat::make('Pro plans', number_format($pro))->description($store.' from the store, '.$granted.' granted'),
            Stat::make('Used AI in 30 days', number_format($active))->description('people'),
            Stat::make('Plants', number_format(Plant::whereNull('archived_at')->count()))->description(Plant::whereNotNull('archived_at')->count().' archived'),
            Stat::make('Spaces', number_format(Space::count())),
        ];
    }
}

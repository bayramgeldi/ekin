<?php

namespace App\Filament\Resources\BillingEvents;

use App\Filament\Resources\BillingEvents\Pages\ListBillingEvents;
use App\Models\BillingEvent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** What RevenueCat told us about purchases, renewals and cancellations, and what the server did about each. Read-only. */
class BillingEventResource extends Resource
{
    protected static ?string $model = BillingEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Billing events';

    protected static ?string $pluralModelLabel = 'billing events';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('type')->badge()->searchable(),
                TextColumn::make('user.email')->label('Person')->placeholder('not an Ekin account')->searchable(),
                TextColumn::make('product')->placeholder('-')->searchable(),
                TextColumn::make('outcome')->badge()->placeholder('-')
                    ->color(fn (?string $state) => match ($state) {
                        'synced' => 'success', 'failed' => 'danger', default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('type')->options(fn () => BillingEvent::query()->distinct()->orderBy('type')->pluck('type', 'type')->all()),
                SelectFilter::make('outcome')->options(['synced' => 'synced', 'failed' => 'failed (RevenueCat will retry)', 'ignored' => 'ignored']),
            ])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBillingEvents::route('/')];
    }
}

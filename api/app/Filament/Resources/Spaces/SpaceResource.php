<?php

namespace App\Filament\Resources\Spaces;

use App\Filament\Resources\Spaces\Pages\ListSpaces;
use App\Models\Space;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Growing spaces, read only. Coordinates are never shown, only whether a location was set. */
class SpaceResource extends Resource
{
    protected static ?string $model = Space::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|\UnitEnum|null $navigationGroup = 'Garden';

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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user:id,email')->withCount('plants');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('user.email')->label('Owner')->searchable(),
                TextColumn::make('kind')->badge(),
                IconColumn::make('indoors')->boolean(),
                TextColumn::make('exposure'),
                TextColumn::make('plants_count')->label('Plants')->numeric()->sortable(),
                IconColumn::make('located')->label('Has location')->boolean()->state(fn (Space $record) => $record->latitude !== null),
                TextColumn::make('timezone')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Created')->dateTime()->sortable(),
            ])
            ->filters([SelectFilter::make('kind')->options(['pot' => 'Pot', 'plot' => 'Plot'])])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSpaces::route('/')];
    }
}

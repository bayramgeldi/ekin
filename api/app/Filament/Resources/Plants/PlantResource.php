<?php

namespace App\Filament\Resources\Plants;

use App\Filament\Resources\Plants\Pages\ListPlants;
use App\Models\Plant;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every plant, read only. Notes are left out on purpose: they are the owner's private text.
 */
class PlantResource extends Resource
{
    protected static ?string $model = Plant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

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
        return parent::getEloquentQuery()->with(['space.user:id,email', 'profile']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('species')->label('Type')->state(fn (Plant $record) => $record->profile?->label ?? config("garden.species.{$record->species}.label", $record->species))->searchable(['species']),
                IconColumn::make('estimated')->label('AI-estimated')->boolean()->state(fn (Plant $record) => $record->profile_id !== null),
                TextColumn::make('space.name')->label('Space'),
                TextColumn::make('space.user.email')->label('Owner')->searchable(),
                TextColumn::make('planted_at')->label('Planted')->date()->sortable(),
                IconColumn::make('archived')->boolean()->state(fn (Plant $record) => $record->archived_at !== null),
                TextColumn::make('archive_reason')->label('Why archived')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Added')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('species')->label('Catalogue type')->options(fn () => collect(config('garden.species'))->map(fn ($s) => $s['label'])->all()),
                Filter::make('estimated')->label('AI-estimated only')->query(fn (Builder $query) => $query->whereNotNull('profile_id')),
                Filter::make('archived')->label('Archived')->query(fn (Builder $query) => $query->whereNotNull('archived_at')),
            ])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPlants::route('/')];
    }
}

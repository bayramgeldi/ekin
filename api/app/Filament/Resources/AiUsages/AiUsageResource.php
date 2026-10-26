<?php

namespace App\Filament\Resources\AiUsages;

use App\Filament\Resources\AiUsages\Pages\ListAiUsages;
use App\Models\AiUsage;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Every AI call that was charged to a person: which feature, how many uses, how many tokens. Never the question or the answer. */
class AiUsageResource extends Resource
{
    protected static ?string $model = AiUsage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|\UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI use';

    protected static ?string $pluralModelLabel = 'AI use';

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
        return parent::getEloquentQuery()->with('user:id,email');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('user.email')->label('Person')->searchable(),
                TextColumn::make('feature')->badge()->searchable(),
                TextColumn::make('units')->numeric()->sortable()->summarize(Sum::make()->label('Uses')),
                TextColumn::make('prompt_tokens')->label('Tokens in')->numeric()->sortable()->summarize(Sum::make()),
                TextColumn::make('completion_tokens')->label('Tokens out')->numeric()->sortable()->summarize(Sum::make()),
            ])
            ->filters([
                SelectFilter::make('feature')->options(fn () => AiUsage::query()->distinct()->orderBy('feature')->pluck('feature', 'feature')->all()),
                Filter::make('period')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAiUsages::route('/')];
    }
}

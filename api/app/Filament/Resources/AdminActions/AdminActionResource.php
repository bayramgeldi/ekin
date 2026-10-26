<?php

namespace App\Filament\Resources\AdminActions;

use App\Filament\Resources\AdminActions\Pages\ListAdminActions;
use App\Models\AdminAction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** What admins did in this panel (who, what, to whom, when). Add-only: rows cannot be edited or removed here. */
class AdminActionResource extends Resource
{
    protected static ?string $model = AdminAction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $pluralModelLabel = 'audit log';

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
                TextColumn::make('admin_email')->label('Admin')->searchable(),
                TextColumn::make('action')->badge()->searchable(),
                TextColumn::make('target_type')->label('On'),
                TextColumn::make('target_label')->label('Target')->searchable()->placeholder('-'),
                TextColumn::make('details')->state(fn (AdminAction $record) => $record->details ? json_encode($record->details, JSON_UNESCAPED_UNICODE) : '')->wrap(),
            ])
            ->filters([SelectFilter::make('action')->options(fn () => AdminAction::query()->distinct()->orderBy('action')->pluck('action', 'action')->all())])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAdminActions::route('/')];
    }
}

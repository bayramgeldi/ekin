<?php

namespace App\Filament\Resources\PlantIcons;

use App\Filament\Resources\PlantIcons\Pages\ListPlantIcons;
use App\Models\PlantIcon;
use App\Services\AdminAudit;
use App\Services\PlantIcons;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The shared plant pictures drawn by the AI. Look at them, draw one again if it is unflattering, or delete it so the next person
 * who needs it triggers a fresh drawing. Previews are shown as images, so a drawing can never run anything in this page.
 */
class PlantIconResource extends Resource
{
    protected static ?string $model = PlantIcon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|\UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI plant drawings';

    protected static ?string $pluralModelLabel = 'AI plant drawings';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('key')
            ->columns([
                ImageColumn::make('preview')->label('Picture')->imageSize(56)
                    ->state(fn (PlantIcon $record) => 'data:image/svg+xml;base64,'.base64_encode($record->svg)),
                TextColumn::make('key')->searchable(),
                TextColumn::make('label')->searchable(),
                TextColumn::make('model')->toggleable(),
                TextColumn::make('updated_at')->label('Drawn')->dateTime()->sortable(),
            ])
            ->recordActions([
                Action::make('redraw')->label('Redraw')->icon(Heroicon::OutlinedArrowPath)->requiresConfirmation()
                    ->modalDescription('Asks the AI for a new drawing. The old one stays if the new one fails. Costs one AI call.')
                    ->action(function (PlantIcon $record) {
                        $svg = app(PlantIcons::class)->redraw($record->key, $record->label, null);
                        AdminAudit::record('icon.redraw', $record, ['ok' => is_string($svg) && $svg !== 'pending']);
                        is_string($svg) && $svg !== 'pending'
                            ? Notification::make()->title('Redrawn')->success()->send()
                            : Notification::make()->title('Could not redraw right now')->body('The AI is off, over its cap, or did not return a usable drawing.')->danger()->send();
                    }),
                Action::make('remove')->label('Delete')->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()
                    ->modalDescription('Removes this picture. It is drawn again the next time any plant of this kind is shown.')
                    ->action(function (PlantIcon $record) {
                        AdminAudit::record('icon.delete', $record);
                        $record->delete();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPlantIcons::route('/')];
    }
}

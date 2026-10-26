<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\AccountRemoval;
use App\Services\AdminAudit;
use App\Services\AiClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * People who use Ekin. Deliberately limited: it shows account and plan facts and offers a few support actions (grant or end Pro,
 * mark an email confirmed, delete an account). It never shows passwords, notes, locations or photos, and it cannot make anyone an
 * admin (that is only possible with `php artisan ekin:make-admin`).
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'People';

    protected static ?string $recordTitleAttribute = 'email';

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
        $monthStart = now()->startOfMonth();

        return parent::getEloquentQuery()
            ->withCount(['spaces', 'pushTokens'])
            ->withSum(['aiUsages as ai_units_month' => fn ($q) => $q->where('created_at', '>=', $monthStart)], 'units');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable()->copyable(),
                IconColumn::make('email_verified')->label('Confirmed')->boolean()
                    ->state(fn (User $record) => $record->email_verified_at !== null || $record->firebase_uid !== null),
                IconColumn::make('google_linked')->label('Google')->boolean()->state(fn (User $record) => $record->firebase_uid !== null),
                TextColumn::make('plan')->badge()->state(fn (User $record) => $record->isPro() ? 'pro' : 'free')
                    ->color(fn (string $state) => $state === 'pro' ? 'success' : 'gray'),
                TextColumn::make('plan_expires_at')->label('Pro until')->dateTime()->placeholder('-')->sortable(),
                TextColumn::make('ai_units_month')->label('AI this month')->numeric()->default(0)->sortable(),
                TextColumn::make('spaces_count')->label('Spaces')->numeric()->sortable(),
                IconColumn::make('is_admin')->label('Admin')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Joined')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('plan')->options(['free' => 'Free', 'pro' => 'Pro'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'pro' => $query->where('plan', 'pro')->where(fn ($q) => $q->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now())),
                        'free' => $query->where(fn ($q) => $q->where('plan', '!=', 'pro')->orWhere('plan_expires_at', '<=', now())),
                        default => $query,
                    }),
                Filter::make('unconfirmed')->label('Email not confirmed')->query(fn (Builder $query) => $query->whereNull('email_verified_at')->whereNull('firebase_uid')),
                Filter::make('google')->label('Signed in with Google')->query(fn (Builder $query) => $query->whereNotNull('firebase_uid')),
                Filter::make('admins')->label('Admins')->query(fn (Builder $query) => $query->where('is_admin', true)),
            ])
            ->recordActions([ViewAction::make(), ...static::supportActions()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')->columns(3)->schema([
                TextEntry::make('name'),
                TextEntry::make('email')->copyable(),
                TextEntry::make('created_at')->label('Joined')->dateTime(),
                IconEntry::make('email_verified')->label('Email confirmed')->boolean()->state(fn (User $record) => $record->email_verified_at !== null),
                IconEntry::make('google_linked')->label('Google sign-in')->boolean()->state(fn (User $record) => $record->firebase_uid !== null),
                IconEntry::make('is_admin')->label('Admin')->boolean(),
            ]),
            Section::make('Plan and AI')->columns(3)->schema([
                TextEntry::make('plan')->badge()->state(fn (User $record) => $record->isPro() ? 'pro' : 'free'),
                TextEntry::make('plan_expires_at')->label('Pro until')->dateTime()->placeholder('-'),
                TextEntry::make('ai_this_month')->label('AI uses this month')
                    ->state(fn (User $record) => AiClient::usedThisMonth($record).' of '.AiClient::allowance($record)),
                TextEntry::make('ai_total')->label('AI uses ever')->state(fn (User $record) => (int) AiUsage::where('user_id', $record->id)->sum('units')),
                IconEntry::make('ai_explanations')->label('AI planting tips on')->boolean(),
                TextEntry::make('ai_block')->label('AI blocked because')->state(fn (User $record) => match (AiClient::blockFor($record)) {
                    'verify' => 'Email not confirmed', 'limit' => 'Allowance used up', default => 'Not blocked',
                }),
            ]),
            Section::make('Activity')->columns(3)->schema([
                TextEntry::make('spaces_count')->label('Spaces'),
                TextEntry::make('plants_total')->label('Plants (active)')->state(fn (User $record) => \App\Models\Plant::accessibleBy($record)->active()->count()),
                TextEntry::make('push_tokens_count')->label('Phones for push'),
                TextEntry::make('weekly_digest')->label('Weekly summary')->state(fn (User $record) => $record->weekly_digest ? 'on' : 'off'),
                TextEntry::make('reminder_hour')->label('Reminder hour'),
            ]),
        ]);
    }

    /** @return array<int, Action> */
    public static function supportActions(): array
    {
        return [
            Action::make('grantPro')->label('Grant Pro')->icon(Heroicon::OutlinedStar)->color('success')
                ->schema([Select::make('days')->label('For how long')->options([30 => '30 days', 90 => '90 days', 365 => '1 year'])->default(30)->required()])
                ->action(function (User $record, array $data) {
                    $record->forceFill(['plan' => 'pro', 'plan_expires_at' => now()->addDays((int) $data['days'])])->save();
                    AdminAudit::record('user.grant_pro', $record, ['days' => (int) $data['days']]);
                    Notification::make()->title('Pro granted for '.$data['days'].' days')->success()->send();
                }),
            Action::make('endPro')->label('End Pro')->icon(Heroicon::OutlinedXCircle)->color('warning')
                ->visible(fn (User $record) => $record->isPro())->requiresConfirmation()
                ->action(function (User $record) {
                    $record->forceFill(['plan' => 'free', 'plan_expires_at' => null])->save();
                    AdminAudit::record('user.end_pro', $record);
                    Notification::make()->title('Back on the free plan')->success()->send();
                }),
            Action::make('markConfirmed')->label('Confirm email')->icon(Heroicon::OutlinedCheckBadge)
                ->visible(fn (User $record) => $record->email_verified_at === null)->requiresConfirmation()
                ->modalDescription('Marks this email address as confirmed without a code. Use it only after checking with the person.')
                ->action(function (User $record) {
                    $record->forceFill(['email_verified_at' => now()])->save();
                    AdminAudit::record('user.confirm_email', $record);
                    Notification::make()->title('Email marked as confirmed')->success()->send();
                }),
            Action::make('deleteAccount')->label('Delete account')->icon(Heroicon::OutlinedTrash)->color('danger')
                ->visible(fn (User $record) => ! $record->is_admin && $record->id !== auth()->id())
                ->requiresConfirmation()->modalHeading('Delete this account and everything in it?')
                ->modalDescription('Permanently deletes the account, its spaces, plants, history and usage, and its Google sign-in identity. This cannot be undone.')
                ->schema([Textarea::make('reason')->label('Reason (kept in the audit log)')->required()->maxLength(300)])
                ->action(function (User $record, array $data) {
                    AdminAudit::record('user.delete', $record, ['reason' => $data['reason']]);
                    app(AccountRemoval::class)->delete($record);
                    Notification::make()->title('Account deleted')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/'), 'view' => ViewUser::route('/{record}')];
    }
}

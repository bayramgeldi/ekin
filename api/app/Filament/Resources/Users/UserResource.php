<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\AiUsage;
use App\Models\Plant;
use App\Models\User;
use App\Services\AccountRemoval;
use App\Services\AdminAudit;
use App\Services\AiClient;
use App\Services\RevenueCat;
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
                    ->state(fn (User $record) => $record->email_verified_at !== null),
                TextColumn::make('sign_in_provider')->label('Linked sign-in')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'apple.com' => 'Apple', 'google.com' => 'Google', default => 'Other',
                    })->placeholder('Email / password'),
                IconColumn::make('apple_relay')->label('Apple private relay')->boolean()
                    ->state(fn (User $record) => static::usesAppleRelay($record))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('plan')->badge()->state(fn (User $record) => static::planLabel($record))
                    ->color(fn (string $state) => $state === 'free' ? 'gray' : 'success'),
                TextColumn::make('pro_until')->label('Pro until')->state(fn (User $record) => $record->proUntil())->dateTime()->placeholder('-'),
                TextColumn::make('ai_units_month')->label('AI this month')->numeric()->default(0)->sortable(),
                TextColumn::make('spaces_count')->label('Spaces')->numeric()->sortable(),
                IconColumn::make('is_admin')->label('Admin')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Joined')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('plan')->options(['free' => 'Free', 'pro' => 'Pro'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'pro' => $query->where(fn ($q) => $q
                            ->where(fn ($g) => $g->where('plan', 'pro')->where(fn ($d) => $d->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now())))
                            ->orWhere('store_pro_until', '>', now())),
                        'free' => $query->where(fn ($q) => $q->where('plan', '!=', 'pro')->orWhere('plan_expires_at', '<=', now()))
                            ->where(fn ($q) => $q->whereNull('store_pro_until')->orWhere('store_pro_until', '<=', now())),
                        default => $query,
                    }),
                Filter::make('unconfirmed')->label('Email not confirmed')->query(fn (Builder $query) => $query->whereNull('email_verified_at')),
                SelectFilter::make('sign_in_provider')->label('Linked sign-in')->options([
                    'google.com' => 'Google', 'apple.com' => 'Apple', 'password' => 'Email / password only',
                ])->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'google.com' => $query->whereNotNull('firebase_uid')->where(fn (Builder $q) => $q->where('firebase_provider', 'google.com')->orWhereNull('firebase_provider')),
                    'apple.com' => $query->whereNotNull('firebase_uid')->where('firebase_provider', 'apple.com'),
                    'password' => $query->whereNull('firebase_uid'),
                    default => $query,
                }),
                Filter::make('apple_relay')->label('Apple private relay')->query(fn (Builder $query) => $query
                    ->whereNotNull('firebase_uid')->where('firebase_provider', 'apple.com')
                    ->whereRaw('LOWER(email) LIKE ?', ['%@privaterelay.appleid.com'])),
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
                TextEntry::make('sign_in_provider')->label('Linked sign-in')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'apple.com' => 'Apple', 'google.com' => 'Google', default => 'Other',
                    })->placeholder('Email / password'),
                IconEntry::make('apple_relay')->label('Apple private relay email')->boolean()
                    ->state(fn (User $record) => static::usesAppleRelay($record)),
                TextEntry::make('email_verified_at')->label('Email confirmed at')->dateTime()->placeholder('Not recorded'),
                TextEntry::make('sign_in_help')->label('Sign-in support')->columnSpanFull()
                    ->state(fn (User $record) => $record->sign_in_provider === 'apple.com'
                        ? 'Apple may hide the person’s email and only share their name on the first sign-in. A private relay address is expected; do not replace it or link accounts just because names match.'
                        : 'Linked sign-in shows the provider saved on this account. Older Google accounts are included. It does not establish whether a password was set.'),
                IconEntry::make('is_admin')->label('Admin')->boolean(),
            ]),
            Section::make('Plan and AI')->columns(3)->schema([
                TextEntry::make('plan')->badge()->state(fn (User $record) => static::planLabel($record)),
                TextEntry::make('pro_until')->label('Pro until')->state(fn (User $record) => $record->proUntil())->dateTime()->placeholder('-'),
                TextEntry::make('store_product')->label('Store product')->placeholder('-'),
                TextEntry::make('store_synced_at')->label('Last checked with the store')->dateTime()->placeholder('never'),
                TextEntry::make('ai_this_month')->label('AI uses this month')
                    ->state(fn (User $record) => AiClient::usedThisMonth($record).' of '.AiClient::allowance($record)),
                TextEntry::make('ai_total')->label('AI uses ever')->state(fn (User $record) => (int) AiUsage::where('user_id', $record->id)->sum('units')),
                IconEntry::make('ai_explanations')->label('AI planting tips on')->boolean(),
                TextEntry::make('ai_block')->label('AI blocked because')->state(fn (User $record) => AiClient::switchedOff() ? 'AI service switched off or daily cap reached' : match (AiClient::blockFor($record)) {
                    'verify' => 'Email not confirmed', 'limit' => 'Allowance used up', default => 'Not blocked',
                }),
            ]),
            Section::make('Activity')->columns(3)->schema([
                TextEntry::make('spaces_count')->label('Spaces'),
                TextEntry::make('plants_total')->label('Plants (active)')->state(fn (User $record) => Plant::accessibleBy($record)->active()->count()),
                TextEntry::make('push_tokens_count')->label('Phones for push'),
                TextEntry::make('weekly_digest')->label('Weekly summary')->state(fn (User $record) => $record->weekly_digest ? 'on' : 'off'),
                TextEntry::make('reminder_hour')->label('Reminder hour'),
                IconEntry::make('planting_reminders')->label('Monthly planting reminders')->boolean(),
            ]),
        ]);
    }

    private static function usesAppleRelay(User $user): bool
    {
        return $user->sign_in_provider === 'apple.com'
            && str_ends_with(strtolower($user->email), '@privaterelay.appleid.com');
    }

    /** "pro (store)" for a subscription bought in the store, "pro (granted)" for one an admin gave, "free" otherwise. */
    public static function planLabel(User $record): string
    {
        return match ($record->proSource()) {
            'store' => 'pro (store)', 'granted' => 'pro (granted)', default => 'free',
        };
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
            Action::make('checkStore')->label('Check with store')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => app(RevenueCat::class)->configured())
                ->tooltip('Asks RevenueCat what this person has bought and saves the answer. Use it when someone says they paid and still see the free plan.')
                ->action(function (User $record) {
                    $ok = app(RevenueCat::class)->sync($record);
                    AdminAudit::record('user.check_store', $record, ['ok' => $ok]);
                    $ok ? Notification::make()->title('Checked: '.static::planLabel($record->fresh()))->success()->send()
                        : Notification::make()->title('RevenueCat could not be reached; nothing changed')->danger()->send();
                }),
            Action::make('endPro')->label('End granted Pro')->icon(Heroicon::OutlinedXCircle)->color('warning')
                ->modalDescription('Ends Pro that an admin granted. A subscription bought in the store is not affected: the person manages that with Apple or Google.')
                ->visible(fn (User $record) => $record->hasGrantedPro())->requiresConfirmation()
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
                ->modalDescription('Permanently deletes the account, its spaces, plants, history and usage, and its Firebase sign-in identity (Google or Apple). For Apple accounts, ask the person to use Delete account in the iOS app so Apple access is revoked too. This cannot be undone.')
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

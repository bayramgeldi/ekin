<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $appends = ['google_linked', 'sign_in_provider', 'email_verified', 'is_pro'];

    public function getGoogleLinkedAttribute(): bool
    {
        return $this->firebase_uid !== null;
    }

    /** "google.com" or "apple.com" for an account with a linked identity, otherwise null (password only). */
    public function getSignInProviderAttribute(): ?string
    {
        return $this->firebase_uid === null ? null : ($this->firebase_provider ?? 'google.com');
    }

    public function getIsProAttribute(): bool
    {
        return $this->isPro();
    }

    public function getEmailVerifiedAttribute(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** Whether this person may use AI: a confirmed email address (Google sign-in confirms it) so each allowance belongs to a real address. */
    public function canUseAi(): bool
    {
        return ! config('garden.ai_require_verified') || $this->email_verified_at !== null || $this->firebase_uid !== null;
    }

    /** On a paid plan that has not ended: granted by an admin, or bought in the store. */
    public function isPro(): bool
    {
        return $this->hasGrantedPro() || $this->hasStorePro();
    }

    /** Pro given by an admin (or the development switch), optionally until a date. */
    public function hasGrantedPro(): bool
    {
        return $this->plan === 'pro' && ($this->plan_expires_at === null || $this->plan_expires_at->isFuture());
    }

    /** Pro bought through the App Store or Google Play, as last confirmed with RevenueCat. */
    public function hasStorePro(): bool
    {
        return $this->store_pro_until !== null && $this->store_pro_until->isFuture();
    }

    /** Where the current Pro comes from: "store", "granted", or null on the free plan. A store purchase wins, since only it can be managed by the person. */
    public function proSource(): ?string
    {
        return $this->hasStorePro() ? 'store' : ($this->hasGrantedPro() ? 'granted' : null);
    }

    /** When the current Pro ends (null: no end date, or not Pro). */
    public function proUntil(): ?\Carbon\CarbonInterface
    {
        $dates = array_filter([$this->hasStorePro() ? $this->store_pro_until : null, $this->hasGrantedPro() ? $this->plan_expires_at : null]);

        return $dates === [] ? null : collect($dates)->max();
    }

    /**
     * Only admins with a confirmed email may open the admin panel. The is_admin flag is not mass assignable and can only be
     * changed with `php artisan ekin:make-admin`, so nothing in the app or the panel can grant it.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_admin && $this->email_verified_at !== null;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(?string $secret): void
    {
        $this->forceFill(['app_authentication_secret' => $secret])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();
    }

    public function spaces()
    {
        return $this->hasMany(Space::class);
    }

    public function aiUsages()
    {
        return $this->hasMany(AiUsage::class);
    }

    public function pushTokens()
    {
        return $this->hasMany(PushToken::class);
    }

    protected $hidden = [
        'password',
        'remember_token',
        'firebase_uid',
        'firebase_provider',
        'is_admin',
        'store_pro_until',
        'store_product',
        'store_synced_at',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'weekly_digest' => 'boolean',
            'ai_explanations' => 'boolean',
            'plan_expires_at' => 'datetime',
            'store_pro_until' => 'datetime',
            'store_synced_at' => 'datetime',
            'is_admin' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'planting_reminders' => 'boolean',
            'digest_sent_at' => 'datetime',
            'reminder_hour' => 'integer',
            'password' => 'hashed',
        ];
    }
}

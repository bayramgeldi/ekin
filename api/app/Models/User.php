<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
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
    protected $appends = ['google_linked', 'email_verified'];

    public function getGoogleLinkedAttribute(): bool
    {
        return $this->firebase_uid !== null;
    }

    public function getEmailVerifiedAttribute(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function pushTokens()
    {
        return $this->hasMany(PushToken::class);
    }

    protected $hidden = [
        'password',
        'remember_token',
        'firebase_uid',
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
            'planting_reminders' => 'boolean',
            'digest_sent_at' => 'datetime',
            'reminder_hour' => 'integer',
            'password' => 'hashed',
        ];
    }
}

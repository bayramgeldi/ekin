<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApiTokens
{
    public const LIFETIME_DAYS = 30;

    /** Issue a new session token (only its hash is stored) and drop this user's expired tokens. */
    public function issue(User $user): string
    {
        DB::table('api_tokens')->where('user_id', $user->id)->where('expires_at', '<', now())->delete();
        $token = Str::random(64);
        DB::table('api_tokens')->insert(['user_id' => $user->id, 'hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::LIFETIME_DAYS), 'created_at' => now(), 'updated_at' => now()]);

        return $token;
    }

    public function revokeAll(User $user): void
    {
        DB::table('api_tokens')->where('user_id', $user->id)->delete();
    }
}

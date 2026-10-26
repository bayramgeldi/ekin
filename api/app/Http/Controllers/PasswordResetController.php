<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ApiTokens;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Code-based password reset suited to a mobile app: a six-digit code is emailed and entered in the app. */
class PasswordResetController extends Controller
{
    private const VALID_MINUTES = 30;
    private const MAX_WRONG_CODES = 5;

    private function attemptsKey(string $email): string
    {
        return 'password-reset-attempts:'.hash('sha256', mb_strtolower($email));
    }

    private function find(string $email): ?User
    {
        return User::whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
    }

    /** Always answers the same way so it cannot be used to discover which emails have accounts. */
    public function request(Request $r)
    {
        $v = $r->validate(['email' => 'required|email|max:255']);
        if ($user = $this->find($v['email'])) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            DB::table('password_reset_tokens')->updateOrInsert(['email' => $user->email], ['token' => Hash::make($code), 'created_at' => now()]);
            Cache::forget($this->attemptsKey($user->email));
            try {
                Mail::raw("Your Ekin password reset code is $code. It expires in ".self::VALID_MINUTES." minutes. If you did not ask for it, you can ignore this email.",
                    fn ($m) => $m->to($user->email)->subject('Your Ekin reset code'));
            } catch (\Throwable $e) {
                // Same answer either way, so this cannot be used to find out which emails have accounts; the cause goes to the log.
                Log::error('mail.failed', ['kind' => 'password-reset', 'error' => $e::class.': '.$e->getMessage()]);
            }
        }

        return response()->json(['message' => 'If that email has an account, a reset code is on its way.'], 202);
    }

    public function reset(Request $r, ApiTokens $tokens)
    {
        $v = $r->validate(['email' => 'required|email|max:255', 'code' => 'required|digits:6', 'password' => 'required|string|min:10|max:200']);
        $invalid = fn () => abort(422, 'That code is invalid or has expired. Request a new one.');
        $user = $this->find($v['email']) ?? $invalid();
        $row = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        $attempts = (int) Cache::get($this->attemptsKey($user->email), 0);
        if (! $row || $attempts >= self::MAX_WRONG_CODES || CarbonImmutable::parse($row->created_at)->addMinutes(self::VALID_MINUTES)->isPast()) {
            $invalid();
        }
        if (! Hash::check($v['code'], $row->token)) {
            Cache::put($this->attemptsKey($user->email), $attempts + 1, now()->addMinutes(self::VALID_MINUTES));
            $invalid();
        }
        DB::transaction(function () use ($user, $v, $tokens) {
            $user->password = $v['password'];
            $user->save();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $tokens->revokeAll($user);
        });
        Cache::forget($this->attemptsKey($user->email));

        return response()->noContent();
    }
}

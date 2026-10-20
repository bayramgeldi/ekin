<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/** Confirms that a person controls their email address, using a six-digit code like the password reset flow. */
class EmailVerificationController extends Controller
{
    private const VALID_MINUTES = 30;
    private const MAX_WRONG_CODES = 5;

    private function attemptsKey(string $email): string
    {
        return 'email-verify-attempts:'.hash('sha256', mb_strtolower($email));
    }

    public function send(Request $r)
    {
        $user = $r->user();
        if ($user->email_verified_at) {
            return response()->json(['message' => 'Your email address is already verified.'], 422);
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::table('email_verifications')->updateOrInsert(['email' => $user->email], ['token' => Hash::make($code), 'created_at' => now()]);
        Cache::forget($this->attemptsKey($user->email));
        Mail::raw("Your Ekin verification code is $code. It expires in ".self::VALID_MINUTES." minutes. If you did not create an Ekin account, you can ignore this email.",
            fn ($m) => $m->to($user->email)->subject('Verify your Ekin email'));

        return response()->json(['message' => 'A verification code is on its way.'], 202);
    }

    public function confirm(Request $r)
    {
        $v = $r->validate(['code' => 'required|digits:6']);
        $user = $r->user();
        $invalid = fn () => abort(422, 'That code is invalid or has expired. Request a new one.');
        $row = DB::table('email_verifications')->where('email', $user->email)->first();
        $attempts = (int) Cache::get($this->attemptsKey($user->email), 0);
        if (! $row || $attempts >= self::MAX_WRONG_CODES || CarbonImmutable::parse($row->created_at)->addMinutes(self::VALID_MINUTES)->isPast()) {
            $invalid();
        }
        if (! Hash::check($v['code'], $row->token)) {
            Cache::put($this->attemptsKey($user->email), $attempts + 1, now()->addMinutes(self::VALID_MINUTES));
            $invalid();
        }
        $user->forceFill(['email_verified_at' => now()])->save();
        DB::table('email_verifications')->where('email', $user->email)->delete();
        Cache::forget($this->attemptsKey($user->email));

        return $user->fresh();
    }
}

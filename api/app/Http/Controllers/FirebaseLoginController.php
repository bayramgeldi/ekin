<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FirebaseIdentityVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FirebaseLoginController
{
    public function login(Request $request, FirebaseIdentityVerifier $verifier)
    {
        $data = $request->validate(['id_token' => 'required|string|max:12000']);
        $identity = $verifier->verify($data['id_token']);
        return DB::transaction(function () use ($identity) {
            $user = User::where('firebase_uid', $identity['uid'])->lockForUpdate()->first();
            if (! $user) {
                // A matching email alone must not attach a new identity to an
                // existing password account. Require its authenticated session.
                abort_if(User::whereRaw('lower(email) = ?', [$identity['email']])->exists(), 409, 'Sign in with your existing password, then choose Link Google account.');
                $user = User::create(['name' => $identity['name'], 'email' => $identity['email'], 'password' => Str::random(64)]);
                $user->forceFill(['firebase_uid' => $identity['uid'], 'email_verified_at' => now()])->save();
            }
            $token = Str::random(64);
            DB::table('api_tokens')->insert(['user_id' => $user->id, 'hash' => hash('sha256', $token), 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);
            return ['token' => $token, 'user' => $user];
        });
    }

    public function link(Request $request, FirebaseIdentityVerifier $verifier)
    {
        $data = $request->validate(['id_token' => 'required|string|max:12000']);
        $identity = $verifier->verify($data['id_token']);
        return DB::transaction(function () use ($request, $identity) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless(mb_strtolower($user->email) === $identity['email'], 422, 'Choose the Google account matching your Ekin email.');
            abort_if($user->firebase_uid && $user->firebase_uid !== $identity['uid'], 409, 'A different Google account is already linked.');
            abort_if(User::where('firebase_uid', $identity['uid'])->where('id', '!=', $user->id)->exists(), 409, 'This Google account is already linked elsewhere.');
            $user->forceFill(['firebase_uid' => $identity['uid'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            return ['user' => $user];
        });
    }
}

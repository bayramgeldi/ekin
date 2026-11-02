<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Auth;

/** Permanently deletes an account and everything under it, including its Firebase identity (Google or Apple). */
class AccountRemoval
{
    public function delete(User $user): void
    {
        $firebaseUid = $user->firebase_uid;
        // Their purchase history at RevenueCat goes too (the subscription itself continues at Apple or Google until they cancel it there).
        app(RevenueCat::class)->forget($user);
        // Foreign keys cascade to tokens, spaces, plants, care tasks, event actions, AI use and estimated care details.
        $user->delete();
        // Also remove the Firebase identity (Google or Apple). Best effort: the local deletion has already succeeded and must not fail
        // because Firebase is unreachable, so a failure is logged (without the identity) for an operator to follow up.
        if ($firebaseUid) {
            try {
                app(Auth::class)->deleteUser($firebaseUid);
            } catch (\Throwable) {
                Log::warning('firebase.delete_user.failed');
            }
        }
    }
}

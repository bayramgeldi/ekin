<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/** Permanently deletes an account and everything under it, including its Google/Firebase identity. */
class AccountRemoval
{
    public function delete(User $user): void
    {
        $firebaseUid = $user->firebase_uid;
        // Foreign keys cascade to tokens, spaces, plants, care tasks, event actions, AI use and estimated care details.
        $user->delete();
        // Also remove the Google/Firebase identity. Best effort: the local deletion has already succeeded and must not fail
        // because Firebase is unreachable, so a failure is logged (without the identity) for an operator to follow up.
        if ($firebaseUid) {
            try {
                app(\Kreait\Firebase\Contract\Auth::class)->deleteUser($firebaseUid);
            } catch (\Throwable) {
                Log::warning('firebase.delete_user.failed');
            }
        }
    }
}

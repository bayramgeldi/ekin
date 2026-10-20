<?php

namespace App\Http\Controllers;

use App\Models\CareTask;
use App\Models\EventAction;
use App\Models\Plant;
use App\Models\Space;
use App\Services\ApiTokens;
use App\Services\CarePlanner;
use App\Services\FirebaseIdentityVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountController extends Controller
{
    public function logout(Request $r)
    {
        DB::table('api_tokens')->where('hash', hash('sha256', $r->bearerToken()))->delete();

        return response()->noContent();
    }

    public function logoutEverywhere(Request $r, ApiTokens $tokens)
    {
        $tokens->revokeAll($r->user());

        return response()->noContent();
    }

    public function update(Request $r, CarePlanner $planner)
    {
        $v = $r->validate(['reminder_hour' => 'required|integer|between:0,23']);
        $user = $r->user();
        DB::transaction(function () use ($user, $v, $planner) {
            $user->forceFill(['reminder_hour' => $v['reminder_hour']])->save();
            // Open soil checks keep their day but move to the new local hour.
            CareTask::whereNull('completed_at')->whereHas('plant.space', fn ($q) => $q->where('user_id', $user->id))->with('plant.space.user')->get()
                ->each(fn ($task) => $task->update(['due_at' => $planner->atReminderHour($task->due_at, $task->plant->space)]));
        });

        return $user->fresh();
    }

    /** Everything Ekin stores about the signed-in user, as one downloadable JSON document. */
    public function export(Request $r)
    {
        $user = $r->user();
        $spaces = Space::where('user_id', $user->id)->with('plants.tasks', 'plants.journal', 'plants.profile')->get();
        $plantIds = $spaces->flatMap->plants->pluck('id');

        return response()->json([
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['name', 'email', 'reminder_hour', 'created_at']) + ['google_linked' => $user->google_linked],
            'spaces' => $spaces,
            'event_actions' => EventAction::whereIn('plant_id', $plantIds)->get(),
        ])->header('Content-Disposition', 'attachment; filename="ekin-export.json"');
    }

    /** Permanently delete the account and everything under it. Requires the password, or a fresh Google sign-in. */
    public function destroy(Request $r, FirebaseIdentityVerifier $verifier)
    {
        $user = $r->user();
        $v = $r->validate(['password' => 'nullable|string|max:200', 'id_token' => 'nullable|string|max:12000']);
        $byPassword = isset($v['password']) && Hash::check($v['password'], $user->password);
        $byGoogle = false;
        if (! $byPassword && isset($v['id_token']) && $user->firebase_uid) {
            $identity = $verifier->verify($v['id_token']);
            $byGoogle = hash_equals($user->firebase_uid, $identity['uid']);
        }
        abort_unless($byPassword || $byGoogle, 403, 'Confirm with your password or Google account to delete your account.');
        $firebaseUid = $user->firebase_uid;
        // Foreign keys cascade to tokens, spaces, plants, care tasks and event actions.
        $user->delete();
        // Also remove the Google/Firebase identity. Best effort: the local deletion has already succeeded and must not fail
        // because Firebase is unreachable, so a failure is logged (without the identity) for an operator to follow up.
        if ($firebaseUid) {
            try {
                app(\Kreait\Firebase\Contract\Auth::class)->deleteUser($firebaseUid);
            } catch (\Throwable) {
                \Illuminate\Support\Facades\Log::warning('firebase.delete_user.failed');
            }
        }

        return response()->noContent();
    }
}

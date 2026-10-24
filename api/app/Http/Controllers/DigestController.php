<?php

namespace App\Http\Controllers;

use App\Services\DigestService;
use App\Services\GardenFingerprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DigestController extends Controller
{
    public function show(Request $r, DigestService $digest)
    {
        // Kept for two minutes per person; any change to their garden gives a new key and so a fresh digest (see GardenFingerprint).
        $user = $r->user();

        return Cache::remember("digest:{$user->id}:".GardenFingerprint::for($user), now()->addMinutes(2), fn () => $digest->build($user));
    }

    /** Same digest with the summary rephrased by the AI (validated; falls back to the rule text). Rate limited by the route. */
    public function summary(Request $r, DigestService $digest)
    {
        return $digest->build($r->user(), true);
    }

    /** Notification preferences for the weekly digest and the monthly "what to plant" reminder. */
    public function preferences(Request $r)
    {
        $v = $r->validate(['weekly_digest' => 'sometimes|boolean', 'planting_reminders' => 'sometimes|boolean', 'ai_explanations' => 'sometimes|boolean']);
        $user = $r->user();
        $user->forceFill($v)->save();

        return $user->fresh();
    }
}

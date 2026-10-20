<?php

namespace App\Http\Controllers;

use App\Services\DigestService;
use Illuminate\Http\Request;

class DigestController extends Controller
{
    public function show(Request $r, DigestService $digest)
    {
        return $digest->build($r->user());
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

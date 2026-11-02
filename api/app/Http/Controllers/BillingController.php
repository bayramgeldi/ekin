<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RevenueCat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BillingController extends Controller
{
    /**
     * The app calls this right after a purchase or a restore. The server asks RevenueCat what the person is entitled to (it does not
     * believe the app), saves it, and answers with the same plan and allowance summary as /ai/usage.
     */
    public function sync(Request $r, RevenueCat $revenueCat)
    {
        if (! $revenueCat->configured()) {
            return response()->json(['message' => 'Purchases are not switched on for this server yet.'], 503);
        }
        if (! $revenueCat->sync($r->user())) {
            return response()->json(['message' => 'We could not confirm your purchase just now. Please try again in a moment; if you were charged, Restore purchases on the Ekin Pro screen will fix it.'], 502);
        }

        $fresh = $r->user()->fresh();
        $r->setUserResolver(fn () => $fresh);

        return app(AiController::class)->usage($r);
    }

    /**
     * RevenueCat's webhook. It is only a nudge: the body is not trusted for entitlement, the server asks RevenueCat afterwards. The shared
     * secret is set in the RevenueCat dashboard as the Authorization header (Bearer <REVENUECAT_WEBHOOK_SECRET>).
     */
    public function webhook(Request $r, RevenueCat $revenueCat)
    {
        $secret = (string) config('garden.revenuecat_webhook_secret');
        abort_if($secret === '' || ! $revenueCat->configured(), 503, 'Not configured.');
        abort_unless(hash_equals('Bearer '.$secret, (string) $r->header('Authorization')), 401, 'Unauthorised.');
        $event = $r->json('event');
        abort_unless(is_array($event) && is_string($event['id'] ?? null) && is_string($event['type'] ?? null), 422, 'Not a RevenueCat event.');

        $ids = array_filter(array_merge([$event['app_user_id'] ?? null, $event['original_app_user_id'] ?? null], (array) ($event['aliases'] ?? []), (array) ($event['transferred_to'] ?? [])), 'is_string');
        $userIds = array_values(array_unique(array_filter(array_map([RevenueCat::class, 'userIdFrom'], $ids))));
        // Only people who still exist: an event for a deleted account must not fail (RevenueCat would redeliver it for days).
        $users = User::whereIn('id', $userIds)->get();
        $inserted = DB::table('billing_events')->insertOrIgnore([
            'provider' => 'revenuecat', 'event_id' => mb_substr($event['id'], 0, 120), 'type' => mb_substr($event['type'], 0, 40),
            'app_user_id' => isset($event['app_user_id']) && is_string($event['app_user_id']) ? mb_substr($event['app_user_id'], 0, 120) : null,
            'user_id' => $users->first()?->id, 'product' => isset($event['product_id']) && is_string($event['product_id']) ? mb_substr($event['product_id'], 0, 120) : null,
            'created_at' => now(),
        ]);
        // A repeated delivery needs no second lookup, but a transfer or an unknown person still gets one.
        $outcome = 'ignored';
        foreach ($users as $user) {
            $outcome = $revenueCat->sync($user) ? 'synced' : 'failed';
        }
        if ($outcome === 'failed') {
            // Tell RevenueCat to retry later: it keeps redelivering until it gets a 2xx.
            Log::warning('revenuecat.webhook_sync_failed', ['type' => $event['type']]);
            DB::table('billing_events')->where('provider', 'revenuecat')->where('event_id', $event['id'])->update(['outcome' => 'failed']);

            return response()->json(['ok' => false], 500);
        }
        DB::table('billing_events')->where('provider', 'revenuecat')->where('event_id', $event['id'])->update(['outcome' => $outcome]);

        return response()->json(['ok' => true, 'duplicate' => $inserted === 0]);
    }
}

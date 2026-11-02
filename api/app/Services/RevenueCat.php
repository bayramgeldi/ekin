<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Subscriptions bought through the App Store or Google Play are handled by RevenueCat. The app tells RevenueCat who the person is
 * (their Ekin id, see appUserId) and buys through it; this class asks RevenueCat's server API what that person is entitled to and
 * records it on the account. The server never trusts what the app or a webhook body claims: every change starts with asking
 * RevenueCat directly, using the secret key that only this server holds.
 */
class RevenueCat
{
    public function configured(): bool
    {
        return (string) config('garden.revenuecat_secret_key') !== '';
    }

    /** The id the app gives RevenueCat for a person. Prefixed so it can never be confused with an anonymous RevenueCat id. */
    public static function appUserId(User $user): string
    {
        return 'ekin_'.$user->id;
    }

    /** Turn an id from RevenueCat (or one of its aliases) back into an Ekin user id, or null if it is not one of ours. */
    public static function userIdFrom(?string $appUserId): ?int
    {
        return $appUserId !== null && preg_match('/^ekin_(\d{1,18})$/', $appUserId, $m) ? (int) $m[1] : null;
    }

    /**
     * Ask RevenueCat what this person is entitled to and save it. Returns whether the answer was obtained: false means RevenueCat
     * could not be reached or refused, and nothing was changed.
     */
    public function sync(User $user): bool
    {
        if (! $this->configured()) {
            return false;
        }
        try {
            $response = Http::withToken((string) config('garden.revenuecat_secret_key'))->acceptJson()->connectTimeout(5)->timeout(15)
                ->get(rtrim((string) config('garden.revenuecat_api_url'), '/').'/subscribers/'.rawurlencode(self::appUserId($user)));
        } catch (\Throwable $e) {
            Log::warning('revenuecat.unreachable', ['error' => $e::class]);

            return false;
        }
        if ($response->status() === 404) {
            $this->save($user, null, null);

            return true;
        }
        if (! $response->successful()) {
            Log::warning('revenuecat.refused', ['status' => $response->status()]);

            return false;
        }
        $entitlement = $response->json('subscriber.entitlements')[config('garden.revenuecat_entitlement')] ?? null;
        $until = null;
        if (is_array($entitlement)) {
            // A lifetime entitlement has no end date: treat it as far in the future.
            $until = ($entitlement['expires_date'] ?? null) ? CarbonImmutable::parse($entitlement['expires_date']) : CarbonImmutable::parse('2100-01-01');
        }
        $this->save($user, $until && $until->isFuture() ? $until : null, is_array($entitlement) ? ($entitlement['product_identifier'] ?? null) : null);

        return true;
    }

    private function save(User $user, ?CarbonImmutable $until, ?string $product): void
    {
        $user->forceFill(['store_pro_until' => $until, 'store_product' => $until ? $product : null, 'store_synced_at' => now()])->save();
    }

    /** Remove a person's record at RevenueCat when their account is deleted. Best effort: failure is logged, never raised. */
    public function forget(User $user): void
    {
        if (! $this->configured()) {
            return;
        }
        try {
            Http::withToken((string) config('garden.revenuecat_secret_key'))->connectTimeout(5)->timeout(15)
                ->delete(rtrim((string) config('garden.revenuecat_api_url'), '/').'/subscribers/'.rawurlencode(self::appUserId($user)));
        } catch (\Throwable $e) {
            Log::warning('revenuecat.delete_failed', ['error' => $e::class]);
        }
    }
}

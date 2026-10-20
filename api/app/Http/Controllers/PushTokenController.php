<?php

namespace App\Http\Controllers;

use App\Models\PushToken;
use Illuminate\Http\Request;

/** A phone registers its Expo push token so the server can notify it when the app is closed. */
class PushTokenController extends Controller
{
    private const FORMAT = '/^(Exponent|Expo)PushToken\[[A-Za-z0-9_-]{10,100}\]$/';

    public function store(Request $r)
    {
        $v = $r->validate(['token' => ['required', 'string', 'regex:'.self::FORMAT], 'platform' => 'nullable|in:ios,android,web']);
        // A device belongs to whoever signed in last, so a shared phone never notifies the previous person.
        PushToken::updateOrCreate(['token' => $v['token']], ['user_id' => $r->user()->id, 'platform' => $v['platform'] ?? null]);

        return response()->noContent();
    }

    public function destroy(Request $r)
    {
        $v = $r->validate(['token' => 'required|string|max:200']);
        PushToken::where('token', $v['token'])->where('user_id', $r->user()->id)->delete();

        return response()->noContent();
    }
}

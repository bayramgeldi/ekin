<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        $row = $token ? DB::table('api_tokens')->where('hash', hash('sha256', $token))->where('expires_at', '>', now())->first() : null;
        abort_unless($row, 401, 'Please sign in.');
        $user = User::findOrFail($row->user_id);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}

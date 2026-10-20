<?php

namespace App\Http\Middleware;

use App\Services\AiClient;
use Closure;
use Illuminate\Http\Request;

/**
 * When an AI feature fell back to rule text because the person must confirm their email or has used their allowance, say so in an
 * X-Ai-Block header ("verify" or "limit") so the app can show the right prompt instead of just a worse answer.
 */
class ReportAiBlock
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($reason = app(AiClient::class)->blocked()) {
            $response->headers->set('X-Ai-Block', $reason);
        }

        return $response;
    }
}

<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Server-sent events. Each event is one JSON object on a `data:` line: {"type":"delta","text":"..."} while the answer is
 * written, then {"type":"done", ...the final result} (which replaces the streamed text) or {"type":"error"}.
 */
class Sse
{
    public static function response(callable $run): StreamedResponse
    {
        return new StreamedResponse(function () use ($run) {
            $send = function (array $event) {
                echo 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            try {
                $run($send);
            } catch (\Throwable $e) {
                report($e);
                $send(['type' => 'error', 'message' => 'Something went wrong. Please try again.']);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no', 'Connection' => 'keep-alive']);
    }

    /** True when a model answer is safe to show: not empty, no leaked reasoning tags. */
    public static function usable(?string $text, int $max = 4000): bool
    {
        return is_string($text) && trim($text) !== '' && mb_strlen($text) <= $max && ! preg_match('/<\/?think\b/i', $text);
    }
}

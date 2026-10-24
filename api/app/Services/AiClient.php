<?php

namespace App\Services;

use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talks to any OpenAI-compatible chat API: Gemini by default, or a local server such as LM Studio.
 * Every method returns null instead of throwing, so callers fall back to rule text.
 *
 * When a user is set (the `ai` route middleware does this) each call is counted against their monthly allowance, and an
 * exhausted allowance returns null without calling the provider.
 */
class AiClient
{
    private ?User $user = null;

    private string $feature = 'ai';

    public function forUser(?User $user, string $feature = 'ai'): static
    {
        $this->user = $user;
        $this->feature = mb_substr($feature, 0, 60);

        return $this;
    }

    /** Calls per month a person may use (Pro gets more than free); photos count more. */
    public static function allowance(?User $user = null): int
    {
        return max(0, (int) config($user !== null && $user->isPro() ? 'garden.ai_monthly_allowance' : 'garden.ai_free_allowance'));
    }

    /**
     * Why AI cannot be used for this person right now: "verify" (no confirmed email or Google sign-in yet), "limit" (this month's
     * allowance is used up) or null if it can. `$units` is what the next call would cost.
     */
    public static function blockFor(User $user, int $units = 1): ?string
    {
        if (! $user->canUseAi()) {
            return 'verify';
        }

        return self::usedThisMonth($user) + $units > self::allowance($user) ? 'limit' : null;
    }

    private ?string $blocked = null;

    /** The reason the last call was refused without reaching the provider, if it was ("verify" or "limit"). */
    public function blocked(): ?string
    {
        return $this->blocked;
    }

    public static function usedThisMonth(User $user): int
    {
        return (int) AiUsage::where('user_id', $user->id)->where('created_at', '>=', now()->startOfMonth())->sum('units');
    }

    /**
     * Run work that is the service's own (not a person's request), such as drawing a shared plant icon, so it is not counted
     * against anyone's monthly allowance.
     */
    public function unmetered(callable $work): mixed
    {
        [$user, $feature] = [$this->user, $this->feature];
        $this->user = null;
        try {
            return $work();
        } finally {
            $this->user = $user;
            $this->feature = $feature;
        }
    }

    /** @param array{model?: string, reasoning?: string, max_tokens?: int} $options per-call overrides of the configured model, thinking effort and output size */
    public function complete(array $messages, int $timeout = 30, ?array $schema = null, array $options = []): ?string
    {
        if (! $this->ready($messages)) {
            return null;
        }
        try {
            $body = $this->body($messages, $schema, $options);
            $json = $this->client($timeout)->post($this->url(), $body)->throw()->json();
            self::countCall();
            $answer = $json['choices'][0]['message']['content'] ?? null;
            $text = is_string($answer) && trim($answer) !== '' ? trim($answer) : null;
            if ($text !== null) {
                $this->record($messages, $json['usage'] ?? null);
            }

            return $text;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Stream a free-text answer. `$onDelta` receives each piece as it arrives; the full text is returned at the end, or null
     * if nothing usable came back (the caller then sends its fallback, replacing anything already shown).
     */
    public function stream(array $messages, callable $onDelta, int $timeout = 60): ?string
    {
        if (! $this->ready($messages)) {
            return null;
        }
        try {
            $body = $this->body($messages, null) + ['stream' => true, 'stream_options' => ['include_usage' => true]];
            $stream = $this->client($timeout)->withOptions(['stream' => true])->post($this->url(), $body)->throw()->toPsrResponse()->getBody();
            self::countCall();
            $text = '';
            $usage = null;
            $buffer = '';
            while (! $stream->eof()) {
                $buffer .= $stream->read(1024);
                while (($end = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $end));
                    $buffer = substr($buffer, $end + 1);
                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $payload = trim(substr($line, 5));
                    if ($payload === '[DONE]') {
                        break 2;
                    }
                    $chunk = json_decode($payload, true);
                    if (! is_array($chunk)) {
                        continue;
                    }
                    $usage = $chunk['usage'] ?? $usage;
                    $piece = $chunk['choices'][0]['delta']['content'] ?? null;
                    if (is_string($piece) && $piece !== '') {
                        $text .= $piece;
                        $onDelta($piece);
                    }
                }
            }
            if (trim($text) === '') {
                return null;
            }
            $this->record($messages, $usage);

            return trim($text);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function todayKey(): string
    {
        return 'ai-calls:'.now()->toDateString();
    }

    /** Every request that reaches the provider is counted for the day, whoever asked (people, icon drawing, anything). */
    private static function countCall(): void
    {
        $key = self::todayKey();
        Cache::add($key, 0, now()->addDays(2));
        Cache::increment($key);
    }

    public static function callsToday(): int
    {
        return (int) Cache::get(self::todayKey(), 0);
    }

    /** The day's overall cost guard: AI_ENABLED is a kill switch, AI_DAILY_CALL_CAP stops everything for the day once reached. */
    public static function switchedOff(): bool
    {
        if (! config('garden.ai_enabled')) {
            return true;
        }
        $cap = (int) config('garden.ai_daily_call_cap');
        if ($cap > 0 && self::callsToday() >= $cap) {
            // One warning a day is enough to act on; the log line is what an alert should watch for.
            if (Cache::add('ai-cap-logged:'.now()->toDateString(), true, now()->addDays(2))) {
                Log::warning('ai.daily_cap_reached', ['cap' => $cap]);
            }

            return true;
        }

        return false;
    }

    private function ready(array $messages): bool
    {
        if (! config('garden.ai_base_url') || ! config('garden.ai_model') || self::switchedOff()) {
            return false;
        }

        if ($this->user === null) {
            return true;
        }
        $this->blocked = self::blockFor($this->user, $this->units($messages)) ?? $this->blocked;

        return self::blockFor($this->user, $this->units($messages)) === null;
    }

    private function client(int $timeout)
    {
        $client = Http::connectTimeout(5)->timeout(min($timeout, (int) config('garden.ai_timeout')));
        if (config('garden.ai_key')) {
            $client = $client->withToken(config('garden.ai_key'));
        }

        return $client;
    }

    private function url(): string
    {
        return rtrim(config('garden.ai_base_url'), '/').'/chat/completions';
    }

    private function body(array $messages, ?array $schema, array $options = []): array
    {
        $body = ['model' => $options['model'] ?? config('garden.ai_model'), 'messages' => $messages, 'max_tokens' => (int) config('garden.ai_max_tokens')];
        if ($effort = $options['reasoning'] ?? config('garden.ai_reasoning')) {
            $body['reasoning_effort'] = $effort;
        }
        if ($schema) {
            $body['max_tokens'] = $body['max_tokens'] * 2;
            $body['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'plant_explanations', 'strict' => true, 'schema' => $schema]];
        }
        if (isset($options['max_tokens'])) {
            $body['max_tokens'] = (int) $options['max_tokens'];
        }

        return $body;
    }

    /** A call with an image counts as several, because it costs several times more. */
    private function units(array $messages): int
    {
        return $this->hasImage($messages) ? max(1, (int) config('garden.ai_photo_units')) : 1;
    }

    private function hasImage(array $messages): bool
    {
        foreach ($messages as $m) {
            foreach (is_array($m['content'] ?? null) ? $m['content'] : [] as $part) {
                if (($part['type'] ?? null) === 'image_url') {
                    return true;
                }
            }
        }

        return false;
    }

    private function record(array $messages, ?array $usage): void
    {
        if ($this->user === null) {
            return;
        }
        AiUsage::create([
            'user_id' => $this->user->id,
            'feature' => $this->feature,
            'units' => $this->units($messages),
            'prompt_tokens' => $usage['prompt_tokens'] ?? null,
            'completion_tokens' => $usage['completion_tokens'] ?? null,
            'created_at' => now(),
        ]);
    }
}

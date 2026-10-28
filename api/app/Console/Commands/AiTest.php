<?php

namespace App\Console\Commands;

use App\Services\AiClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class AiTest extends Command
{
    protected $signature = 'ekin:ai-test {--image : also check the icon-drawing model}';

    protected $description = 'Check the AI settings with one tiny real call and show what the provider answers';

    public function handle(AiClient $ai): int
    {
        $key = (string) config('garden.ai_key');
        $this->table(['Setting', 'Value'], [
            ['Base URL (AI_BASE_URL)', (string) config('garden.ai_base_url')],
            ['Model (AI_MODEL)', (string) config('garden.ai_model')],
            ['Icon model (AI_ICON_MODEL)', (string) config('garden.ai_icon_model')],
            ['Key set (AI_API_KEY)', $key !== '' ? 'yes ('.substr($key, 0, 4).'…, '.strlen($key).' characters)' : 'NO'],
            ['Thinking effort (AI_REASONING)', (string) config('garden.ai_reasoning') ?: '(not sent)'],
            ['Switched on (AI_ENABLED)', config('garden.ai_enabled') ? 'yes' : 'NO'],
            ['Daily cap (AI_DAILY_CALL_CAP)', (string) config('garden.ai_daily_call_cap').' (used today: '.AiClient::callsToday().')'],
        ]);
        if (! config('garden.ai_enabled')) {
            $this->warn('AI_ENABLED is false, so every AI feature is off.');

            return self::FAILURE;
        }
        if ($key === '' && str_contains((string) config('garden.ai_base_url'), 'googleapis.com')) {
            $this->error('AI_API_KEY is empty. Create a key in Google AI Studio, set it as a runtime variable and redeploy.');

            return self::FAILURE;
        }
        $failed = false;
        foreach (array_filter([['text model', config('garden.ai_model')], $this->option('image') ? ['icon model', config('garden.ai_icon_model')] : null]) as [$label, $model]) {
            $started = microtime(true);
            try {
                $response = Http::withToken($key)->connectTimeout(5)->timeout(30)
                    ->post(rtrim((string) config('garden.ai_base_url'), '/').'/chat/completions', [
                        'model' => $model, 'max_tokens' => 64,
                        'messages' => [['role' => 'user', 'content' => 'Reply with the single word: ready']],
                        ...(config('garden.ai_reasoning') ? ['reasoning_effort' => config('garden.ai_reasoning')] : []),
                    ]);
            } catch (\Throwable $e) {
                $this->error("$label ($model): could not reach the provider: ".$e->getMessage());
                $failed = true;

                continue;
            }
            $ms = (int) ((microtime(true) - $started) * 1000);
            if ($response->successful()) {
                $this->info("$label ($model): ok in {$ms} ms, answered \"".trim((string) $response->json('choices.0.message.content')).'" ('.($response->json('usage.total_tokens') ?? '?').' tokens)');
            } else {
                $failed = true;
                $this->error("$label ($model): HTTP ".$response->status().' '.substr((string) ($response->json('error.message') ?? $response->json('0.error.message') ?? $response->body()), 0, 300));
                $this->line($this->hint($response->status(), (string) $response->body()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function hint(int $status, string $body): string
    {
        $b = strtolower($body);

        return match (true) {
            $status === 400 && str_contains($b, 'api key') => 'The key is not valid. Create a new one in Google AI Studio and update AI_API_KEY.',
            $status === 401 || $status === 403 => 'The key was rejected or is not allowed to use this API. Check it is a Gemini API key, that the Generative Language API is enabled for its project, and that any key restrictions allow this server.',
            $status === 404 => 'The model name was not found or is no longer available. Check AI_MODEL / AI_ICON_MODEL against Google\'s current model list.',
            $status === 429 => 'Rate or quota limit. Check the project\'s quota and billing in Google AI Studio / Cloud console.',
            $status >= 500 => 'The provider had a problem; try again in a minute.',
            default => 'See the provider\'s message above.',
        };
    }
}

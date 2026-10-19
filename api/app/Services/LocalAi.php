<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class LocalAi
{
    public function complete(array $messages, int $timeout = 90, ?array $schema = null): ?string
    {
        if (! config('garden.ai_base_url') || ! config('garden.ai_model')) {
            return null;
        }
        try {
            $client = Http::connectTimeout(5)->timeout($timeout);
            if (config('garden.ai_key')) {
                $client = $client->withToken(config('garden.ai_key'));
            }
            $body = ['model' => config('garden.ai_model'), 'messages' => $messages, 'max_tokens' => 4096];
            if ($schema) {
                // Keep structured suggestions within a commonly loaded 4K
                // context and reserve generation for final JSON, not reasoning.
                $body['max_tokens'] = 2048;
                $body['reasoning_effort'] = 'none';
                $body['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'plant_explanations', 'strict' => true, 'schema' => $schema]];
            }
            $answer = $client->post(rtrim(config('garden.ai_base_url'), '/').'/chat/completions', $body)->throw()->json('choices.0.message.content');

            return is_string($answer) && trim($answer) !== '' ? trim($answer) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

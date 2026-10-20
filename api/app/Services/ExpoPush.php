<?php

namespace App\Services;

use App\Models\PushToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Sends push notifications through Expo's push service and forgets devices that no longer exist. */
class ExpoPush
{
    private const URL = 'https://exp.host/--/api/v2/push/send';
    private const BATCH = 100;

    /**
     * @param  list<array{to: string, title: string, body: string, data?: array, categoryId?: string}>  $messages
     * @return int number of messages Expo accepted
     */
    public function send(array $messages): int
    {
        $accepted = 0;
        foreach (array_chunk($messages, self::BATCH) as $batch) {
            $payload = array_map(fn ($m) => $m + ['sound' => 'default', 'channelId' => 'plant-care', 'priority' => 'default'], $batch);
            try {
                $client = Http::connectTimeout(5)->timeout(20)->acceptJson();
                if ($token = config('services.expo.token')) {
                    $client = $client->withToken($token);
                }
                $tickets = $client->post(self::URL, $payload)->throw()->json('data');
            } catch (\Throwable) {
                Log::warning('expo.push.failed');

                continue;
            }
            foreach (array_values($batch) as $i => $message) {
                $ticket = $tickets[$i] ?? null;
                if (($ticket['status'] ?? null) === 'ok') {
                    $accepted++;
                } elseif (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered') {
                    PushToken::where('token', $message['to'])->delete();
                }
            }
        }

        return $accepted;
    }
}

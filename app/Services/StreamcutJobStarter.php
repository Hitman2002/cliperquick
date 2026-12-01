<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StreamcutJobStarter
{
    public function start(Event $event): bool
    {
        $baseUrl = config('services.streamcut.engine_base_url');
        $token = config('services.streamcut.engine_token');
        $callbackBaseUrl = config('services.streamcut.callback_base_url');
        $callbackSecret = config('services.streamcut.callback_secret');

        if (! is_string($baseUrl) || blank($baseUrl)
            || ! is_string($token) || blank($token)
            || ! is_string($callbackBaseUrl) || blank($callbackBaseUrl)
            || ! is_string($callbackSecret) || strlen($callbackSecret) < 32) {
            $this->fail($event, 'Streamcut API ili callback nisu podešeni.');

            return false;
        }

        $stream = $event->streamcutStream;
        if ($stream?->protocol !== 'srt' || ! is_string($stream->url) || blank($stream->url)) {
            $this->fail($event, 'Event nema povezan SRT URL za Streamcut.');

            return false;
        }

        $payload = [
            'sources' => [[
                'itemId' => (string) $event->id,
                'title' => $event->home_team.' - '.$event->away_team,
                'stream' => $stream->url,
            ]],
            'match' => array_filter([
                'mode' => 'live',
                'sportEventId' => $event->streamcut_sport_event_id,
            ], fn ($value) => $value !== null),
            'time' => ['utc' => true],
            'callback' => [
                'url' => rtrim($callbackBaseUrl, '/').'/api/events/'.$event->id.'/streamcut',
            ],
        ];

        try {
            $client = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10);
            $endpoint = rtrim($baseUrl, '/').'/jobs';
            $response = $client->post($endpoint, $payload);

            if ($response->status() === 400
                && (str_contains((string) $response->json('error'), 'is not a stream name')
                    || str_contains((string) $response->json('error'), 'is not an SRT link to this engine'))
                && filled($event->streamcut_source_path)) {
                $payload['sources'][0]['stream'] = $event->streamcut_source_path;
                $response = $client->post($endpoint, $payload);
            }
        } catch (ConnectionException $exception) {
            $this->fail($event, 'Veza sa Streamcut API-jem nije uspela.');

            return false;
        }

        $jobId = $response->json('jobId');
        if ($response->status() !== 202 || ! is_string($jobId) || ! preg_match('/^[0-9a-f]{16}$/i', $jobId)) {
            $this->fail($event, 'Streamcut API je vratio HTTP '.$response->status().'.');

            return false;
        }

        $event->update([
            'streamcut_start_job_id' => $jobId,
            'streamcut_started_at' => now(),
            'streamcut_start_attempted_at' => now(),
            'streamcut_start_error' => null,
        ]);

        return true;
    }

    private function fail(Event $event, string $message): void
    {
        $event->update([
            'streamcut_start_attempted_at' => now(),
            'streamcut_start_error' => $message,
        ]);

        Log::warning('Streamcut job nije pokrenut', ['event_id' => $event->id, 'reason' => $message]);
    }
}

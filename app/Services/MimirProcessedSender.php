<?php

namespace App\Services;

use App\Models\Clip;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MimirProcessedSender
{
    public function __construct(private readonly MimirApprovalLogger $logger) {}

    public function send(Clip $clip): Response
    {
        $mimirId = $this->logger->recordingIdFor($clip);
        if ($mimirId === null) {
            throw new RuntimeException('Mimir ID za klip nije pronađen.');
        }

        return $this->sendPayload($this->logger->payload($clip, $mimirId));
    }

    /** @param array{id: string, start: int, end: int, hl_name: string, hl_type: string} $payload */
    public function sendPayload(array $payload, int $timeout = 30): Response
    {
        $url = (string) config('services.mimir.processed_url');
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', (string) ($parts['host'] ?? ''))
            || ! str_starts_with((string) ($parts['path'] ?? ''), '/')
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || preg_match('/\s/', $url)) {
            throw new RuntimeException('MIMIR_PROCESSED_URL mora biti ispravna HTTPS adresa.');
        }

        $attemptId = (string) Str::uuid();
        Log::channel('send_mimir')->info(json_encode([
            'event' => 'mimir.send_attempt',
            'attempt_id' => $attemptId,
            'payload' => $payload,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->withOptions([
                    'verify' => (bool) config('services.mimir.verify_ssl', true),
                    'allow_redirects' => false,
                ])
                ->post($url, $payload)
                ->throw();
        } catch (Throwable $exception) {
            Log::channel('send_mimir')->warning(json_encode([
                'event' => 'mimir.send_failed',
                'attempt_id' => $attemptId,
                'mimir_id' => $payload['id'],
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
                'error_type' => get_class($exception),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            throw $exception;
        }

        Log::channel('send_mimir')->info(json_encode([
            'event' => 'mimir.send_confirmed',
            'attempt_id' => $attemptId,
            'mimir_id' => $payload['id'],
            'http_status' => $response->status(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response;
    }
}

<?php

namespace App\Jobs;

use App\ClipStatus;
use App\Models\Clip;
use App\Services\MimirProcessedSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendMimirApprovedClip implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    public array $backoff = [30, 120];

    /** @param array{id: string, start: int, end: int, hl_name: string, hl_type: string} $payload */
    public function __construct(public readonly int $clipId, public readonly array $payload)
    {
        $this->onConnection('database')->onQueue('default')->afterCommit();
    }

    public function handle(MimirProcessedSender $sender): void
    {
        $clip = Clip::with('event')->find($this->clipId);
        if (! $clip || $clip->status !== ClipStatus::Approved || blank($clip->video_path)) {
            return;
        }

        try {
            $response = $sender->sendPayload($this->payload);
        } catch (Throwable $exception) {
            Log::channel('send_mimir')->error(json_encode([
                'event' => 'mimir.processed_failed',
                'clip_id' => $clip->id,
                'mimir_id' => $this->payload['id'],
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
                'error' => $exception->getMessage(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            throw $exception;
        }
        Log::channel('send_mimir')->info(json_encode([
            'event' => 'mimir.processed_sent',
            'clip_id' => $clip->id,
            'mimir_id' => $this->payload['id'],
            'http_status' => $response->status(),
        ], JSON_THROW_ON_ERROR));
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Mimiru nije poslat odobren klip.', [
            'clip_id' => $this->clipId,
            'exception' => $exception,
        ]);
    }
}

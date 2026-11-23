<?php

namespace App\Services;

use App\ClipStatus;
use App\Jobs\SendMimirApprovedClip;
use App\Models\Clip;
use App\Models\MimirStream;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;

class MimirApprovalLogger
{
    public function recordingIdFor(Clip $clip): ?string
    {
        $sourceUrl = $clip->source_video_url ?: $clip->event->stream_url;

        if ($sourceUrl) {
            $recording = MimirStream::query()
                ->where(fn ($query) => $query->where('url', $sourceUrl)->orWhere('playlist_url', $sourceUrl))
                ->latest('id')->first();

            if ($recording) {
                return $recording->mimir_id;
            }
        }

        return null;
    }

    /**
     * @return array{id: string, start: int, end: int, hl_name: string, hl_type: string}
     */
    public function payload(Clip $clip, string $mimirId): array
    {
        $startSeconds = (int) ($clip->cut_in_seconds ?? $clip->context_cut_in_seconds ?? 0);
        $endSeconds = (int) ($clip->cut_out_seconds ?? $clip->context_cut_out_seconds ?? ($startSeconds + $clip->duration_seconds));

        if ($startSeconds < 0 || $endSeconds <= $startSeconds) {
            throw new InvalidArgumentException('Klip nema ispravan početak i kraj reza za Mimir.');
        }

        return [
            'id' => $mimirId,
            'start' => $startSeconds * 1000,
            'end' => $endSeconds * 1000,
            'hl_name' => $clip->title(),
            'hl_type' => $clip->type->value,
        ];
    }

    /** @throws JsonException */
    public function record(Clip $clip): void
    {
        $mimirId = $this->recordingIdFor($clip);

        if ($mimirId === null) {
            Log::warning('mimir_stream.approved_clip_without_recording', ['clip_id' => $clip->id]);

            return;
        }

        $payload = $this->payload($clip, $mimirId);
        Log::channel('send_mimir')->info(json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));

        if ($clip->status === ClipStatus::Approved && filled($clip->video_path)) {
            SendMimirApprovedClip::dispatch($clip->id, $payload);
        }
    }
}

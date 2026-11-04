<?php

namespace App\Jobs;

use App\ClipStatus;
use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Services\ClipArchiveService;
use App\Services\MimirApprovalLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ArchiveManualClip implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $clipId)
    {
        $this->onConnection('clip_processing')->onQueue('clips');
    }

    public function handle(ClipArchiveService $archive, MimirApprovalLogger $mimirLogger): void
    {
        $clip = Clip::with('event')->find($this->clipId);
        if (! $clip || $clip->status !== ClipStatus::Processing) {
            return;
        }

        $videoPath = null;
        try {
            $event = $clip->event;
            $source = $clip->source_video_url;
            $isMp4 = in_array($source, array_filter([$event->first_half_mp4_url, $event->second_half_mp4_url]), true);
            $videoPath = $isMp4
                ? $archive->archiveRemoteMp4($event, $source, $clip->cut_in_seconds, $clip->cut_out_seconds)
                : $archive->archive($event, CarbonImmutable::parse($clip->occurred_at), $clip->duration_seconds);

            $clip->update(['video_path' => $videoPath, 'status' => ClipStatus::Approved, 'processing_error' => null]);
            if ($isMp4) {
                $mimirLogger->record($clip);
            }
        } catch (Throwable $exception) {
            $clip->update([
                'video_path' => null,
                'status' => ClipStatus::Failed,
                'processing_error' => $exception instanceof ClipArchiveException
                    ? $exception->getMessage() : 'Obrada klipa je prekinuta. Pokušajte ponovo.',
            ]);
            if ($videoPath) {
                $archive->deleteArchivedMedia($videoPath);
            }
            Log::error('Ručni klip nije obrađen.', ['clip_id' => $this->clipId, 'exception' => $exception]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Clip::query()->whereKey($this->clipId)->where('status', ClipStatus::Processing)
            ->update(['status' => ClipStatus::Failed, 'processing_error' => 'Obrada klipa je prekinuta. Pokušajte ponovo.']);
        Log::error('Obrada ručnog klipa je prekinuta.', ['clip_id' => $this->clipId, 'exception' => $exception]);
    }
}

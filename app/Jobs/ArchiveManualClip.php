<?php

namespace App\Jobs;

use App\ClipStatus;
use App\Exceptions\ClipArchiveException;
use App\Exceptions\FinalHighlightStorageException;
use App\Models\Clip;
use App\Services\ClipArchiveService;
use App\Services\FinalHighlightStorage;
use App\Services\FinishClipReplacement;
use App\Services\MimirApprovalLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ArchiveManualClip implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 1800;

    public function __construct(public readonly int $clipId, public readonly ?int $replaceClipId = null)
    {
        $this->onConnection('clip_processing')->onQueue('clips');
    }

    public function handle(ClipArchiveService $archive, MimirApprovalLogger $mimirLogger, FinalHighlightStorage $finalHighlights, FinishClipReplacement $replacement): void
    {
        $clip = Clip::with('event')->find($this->clipId);
        if (! $clip || $clip->status !== ClipStatus::Processing) {
            return;
        }

        $videoPath = null;
        $localPath = null;
        try {
            $event = $clip->event;
            $source = $clip->source_video_url;
            $isMp4 = in_array($source, array_filter([$event->first_half_mp4_url, $event->second_half_mp4_url]), true);
            $localPath = $isMp4
                ? $archive->archiveRemoteMp4($event, $source, $clip->cut_in_seconds, $clip->cut_out_seconds)
                : $archive->archive(
                    $event,
                    $clip->cut_end_epoch_milliseconds !== null
                        ? CarbonImmutable::createFromTimestamp($clip->cut_end_epoch_milliseconds / 1000, 'UTC')
                        : CarbonImmutable::parse($clip->occurred_at),
                    $clip->cut_in_milliseconds !== null && $clip->cut_out_milliseconds !== null
                        ? ($clip->cut_out_milliseconds - $clip->cut_in_milliseconds) / 1000
                        : $clip->duration_seconds,
                );
            $videoPath = $finalHighlights->publish($clip, $localPath);

            if ($this->replaceClipId !== null) {
                $replacement->complete($clip, $this->replaceClipId, $videoPath);
            } else {
                $clip->update(['video_path' => $videoPath, 'status' => ClipStatus::Approved, 'processing_error' => null]);
            }
        } catch (FinalHighlightStorageException $exception) {
            if ($localPath && $localPath !== $videoPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            Log::warning('Prenos finalnog klipa nije uspeo; queue će pokušati ponovo.', [
                'clip_id' => $this->clipId,
                'exception' => $exception,
            ]);
            throw $exception;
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
            if ($localPath && $localPath !== $videoPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            Log::error('Ručni klip nije obrađen.', ['clip_id' => $this->clipId, 'exception' => $exception]);

            return;
        }

        if ($videoPath !== $localPath) {
            try {
                $archive->deleteArchivedMedia($localPath);
            } catch (Throwable $exception) {
                Log::warning('Privremeni medij odobrenog klipa nije obrisan.', ['clip_id' => $this->clipId, 'exception' => $exception]);
            }
        }
        try {
            if ($mimirLogger->recordingIdFor($clip) !== null) {
                $mimirLogger->record($clip);
            }
        } catch (Throwable $exception) {
            Log::warning('Odobreni klip nije poslat u Mimir.', ['clip_id' => $this->clipId, 'exception' => $exception]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Clip::query()->whereKey($this->clipId)->where('status', ClipStatus::Processing)
            ->update(['status' => ClipStatus::Failed, 'processing_error' => 'Obrada klipa je prekinuta. Pokušajte ponovo.']);
        Log::error('Obrada ručnog klipa je prekinuta.', ['clip_id' => $this->clipId, 'exception' => $exception]);
    }
}

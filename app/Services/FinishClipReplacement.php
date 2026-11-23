<?php

namespace App\Services;

use App\ClipStatus;
use App\Exceptions\ClipArchiveException;
use App\Jobs\DeleteReplacedClipMedia;
use App\Models\Clip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class FinishClipReplacement
{
    public function __construct(private readonly ClipArchiveService $archive) {}

    public function complete(Clip $newClip, int $oldClipId, string $newVideoPath): void
    {
        [$oldVideoPath, $oldContextPath] = DB::transaction(function () use ($newClip, $oldClipId, $newVideoPath): array {
            $oldClip = Clip::query()
                ->whereKey($oldClipId)
                ->where('event_id', $newClip->event_id)
                ->where('status', ClipStatus::Approved)
                ->lockForUpdate()
                ->first();

            if (! $oldClip) {
                throw new ClipArchiveException('Klip koji zamenjujete više nije dostupan.');
            }

            $newClip->update(['video_path' => $newVideoPath, 'status' => ClipStatus::Approved, 'processing_error' => null]);
            $oldClip->delete();

            return [$oldClip->video_path, $oldClip->context_video_path];
        });

        if (! $oldVideoPath && ! $oldContextPath) {
            return;
        }

        try {
            DeleteReplacedClipMedia::dispatch($oldVideoPath, $oldContextPath);
        } catch (Throwable $exception) {
            Log::warning('Čišćenje zamenjenog klipa nije stavljeno u red.', [
                'old_clip_id' => $oldClipId,
                'exception' => $exception,
            ]);

            try {
                $this->archive->deleteArchivedMedia($oldVideoPath);
                if ($oldContextPath !== $oldVideoPath) {
                    $this->archive->deleteArchivedMedia($oldContextPath);
                }
            } catch (Throwable $cleanupException) {
                Log::error('Medij zamenjenog klipa nije obrisan.', [
                    'old_clip_id' => $oldClipId,
                    'exception' => $cleanupException,
                ]);
            }
        }
    }
}

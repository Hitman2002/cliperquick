<?php

namespace App\Services;

use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StreamcutContextService
{
    public function __construct(private readonly ClipArchiveService $archive) {}

    public function ensure(Clip $clip): Clip
    {
        return DB::transaction(function () use ($clip): Clip {
            $locked = Clip::query()->whereKey($clip->id)->lockForUpdate()->firstOrFail();
            $event = $locked->event;
            $highlight = $locked->streamcutHighlight?->payload;
            if (! is_array($highlight) || empty($highlight['inUtc']) || empty($highlight['outUtc'])) {
                throw new ClipArchiveException('Za ovaj klip nije dostupan izvor sa UTC vremenom.');
            }

            $before = $event->fineCutBeforeSeconds();
            $after = $event->fineCutAfterSeconds();
            $in = CarbonImmutable::parse($highlight['inUtc']);
            $out = CarbonImmutable::parse($highlight['outUtc']);
            $cutOut = $before + max(1, (int) ceil($in->diffInMilliseconds($out) / 1000));
            if ($locked->context_video_path
                && (str_ends_with($locked->context_video_path, '.m3u8')
                    ? $locked->context_cut_in_seconds >= $before && $locked->context_after_seconds >= $after
                    : $locked->context_cut_in_seconds === $before && $locked->context_cut_out_seconds === $cutOut && $locked->context_after_seconds === $after)
                && Storage::disk('local')->exists($locked->context_video_path)) {
                return $locked;
            }

            try {
                $archived = $this->archive->archiveHlsInterval($event, $in->subSeconds($before), $out->addSeconds($after));
            } catch (ClipArchiveException $exception) {
                if ($locked->context_video_path && Storage::disk('local')->exists($locked->context_video_path)) {
                    return $locked;
                }

                throw $exception;
            }
            $path = $archived['path'];
            $oldPath = $locked->context_video_path;
            $locked->update([
                'context_video_path' => $path,
                'context_cut_in_seconds' => $archived['cut_in'] + $before,
                'context_cut_out_seconds' => $archived['cut_out'] - $after,
                'context_after_seconds' => $after,
            ]);
            if ($oldPath && $oldPath !== $path) {
                DB::afterCommit(fn () => $this->archive->deleteArchivedMedia($oldPath));
            }

            return $locked;
        });
    }
}

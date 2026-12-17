<?php

namespace App\Services\MediaEngine;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class OriginalDvrClipExporter
{
    public function export(string $playlist, float $startSeconds, float $endSeconds, float $framesPerSecond, string $output): void
    {
        $source = realpath($playlist);
        $storageRoot = realpath(storage_path('app'));
        if (! $source || ! $storageRoot || ! str_starts_with($source, $storageRoot.DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('Original DVR playlist must be in local application storage.');
        }
        if ($startSeconds < 0 || $endSeconds <= $startSeconds || $endSeconds - $startSeconds > 120 || $framesPerSecond <= 0 || $framesPerSecond > 120) {
            throw new \InvalidArgumentException('Invalid clip interval or frame rate.');
        }
        if (File::size($source) > 2 * 1024 * 1024) {
            throw new \InvalidArgumentException('Original DVR playlist is too large.');
        }

        $segments = [];
        $elapsed = 0.0;
        $duration = null;
        $discontinuity = false;
        foreach (preg_split('/\R/', File::get($source)) as $line) {
            $line = trim($line);
            if (preg_match('/^#EXTINF:([0-9.]+)/', $line, $matches)) {
                $duration = (float) $matches[1];

                continue;
            }
            if ($line === '#EXT-X-DISCONTINUITY') {
                $discontinuity = true;

                continue;
            }
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! preg_match('/^segment_[0-9]+\.ts$/', $line) || $duration === null || $duration <= 0 || ! is_file(dirname($source).DIRECTORY_SEPARATOR.$line)) {
                throw new \InvalidArgumentException('Original DVR playlist contains an unavailable or unsafe segment.');
            }
            $segments[] = ['file' => $line, 'start' => $elapsed, 'duration' => $duration, 'discontinuity' => $discontinuity];
            $elapsed += $duration;
            $duration = null;
            $discontinuity = false;
        }

        $selected = array_values(array_filter($segments, fn (array $segment): bool => $startSeconds < $segment['start'] + $segment['duration'] && $segment['start'] < $endSeconds + 1 / $framesPerSecond));
        if ($selected === [] || $selected[0]['start'] > $startSeconds || end($selected)['start'] + end($selected)['duration'] < $endSeconds) {
            throw new \RuntimeException('Requested original DVR interval is not fully recorded.');
        }
        if (count($selected) > 128 || array_sum(array_map(fn (array $segment): int => File::size(dirname($source).DIRECTORY_SEPARATOR.$segment['file']), $selected)) > 2 * 1024 * 1024 * 1024) {
            throw new \RuntimeException('Original DVR clip exceeds development export limits.');
        }

        $work = storage_path('app/clip-exports/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:'.(int) ceil(max(array_column($selected, 'duration'))), '#EXT-X-MEDIA-SEQUENCE:0'];
            foreach ($selected as $index => $segment) {
                $name = sprintf('segment_%06d.ts', $index);
                if (! File::copy(dirname($source).DIRECTORY_SEPARATOR.$segment['file'], $work.DIRECTORY_SEPARATOR.$name)) {
                    throw new \RuntimeException('Original DVR segment disappeared during export.');
                }
                if ($index > 0 && $segment['discontinuity']) {
                    $lines[] = '#EXT-X-DISCONTINUITY';
                }
                $lines[] = '#EXTINF:'.number_format($segment['duration'], 6, '.', '').',';
                $lines[] = $name;
            }
            $lines[] = '#EXT-X-ENDLIST';
            File::put($work.DIRECTORY_SEPARATOR.'index.m3u8', implode("\n", $lines)."\n");

            File::ensureDirectoryExists(dirname($output));
            $arguments = [
                'ffmpeg', '-hide_banner', '-loglevel', 'error', '-i', $work.DIRECTORY_SEPARATOR.'index.m3u8',
                '-ss', number_format($startSeconds - $selected[0]['start'], 6, '.', ''),
                '-t', number_format($endSeconds - $startSeconds + 1 / $framesPerSecond, 6, '.', ''),
                '-map', '0:v:0', '-map', '0:a?',
                '-c:v', 'libx264', '-preset', 'ultrafast', '-qp', '0', '-pix_fmt', 'yuv420p',
                '-c:a', 'copy', '-movflags', '+faststart', '-y', $output,
            ];
            $process = new Process($arguments);
            $process->setTimeout(180);
            $process->mustRun();
            if (! is_file($output) || filesize($output) === 0) {
                throw new \RuntimeException('Original DVR export produced no clip.');
            }
        } finally {
            File::deleteDirectory($work);
        }
    }
}

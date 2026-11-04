<?php

namespace App\Services;

use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ClipArchiveService
{
    public function archiveRemoteMp4(Event $event, string $url, int $start, int $end): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $sourcePath = parse_url($url, PHP_URL_PATH);
        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($sourcePath)
            || ! str_ends_with(strtolower($sourcePath), '.mp4') || $start < 0 || $end <= $start || $end - $start > 65535) {
            throw new ClipArchiveException('MP4 izvor ili izabrani rez nisu ispravni.');
        }

        $duration = $end - $start;
        $host = Str::limit((string) (parse_url($url, PHP_URL_HOST) ?: 'izvorni server'), 80);
        $work = storage_path('app/clip-exports/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            $output = $work.DIRECTORY_SEPARATOR.'clip.mp4';
            $created = false;
            foreach ([true, false] as $fastSeek) {
                $input = $url;
                if (! $fastSeek) {
                    $input = $work.DIRECTORY_SEPARATOR.'source.mp4';
                    try {
                        $response = Http::timeout(1800)->withOptions(['sink' => $input])->get($url);
                    } catch (\Throwable $exception) {
                        throw new ClipArchiveException("MP4 izvor {$host} nije dostupan sa ovog servera. Proverite link ili pristup izvornom serveru.", previous: $exception);
                    }
                    if (! $response->successful()) {
                        throw new ClipArchiveException("MP4 izvor {$host} je vratio HTTP {$response->status()}. Proverite link ili dozvole pristupa.");
                    }
                    if (! File::exists($input) || File::size($input) === 0) {
                        throw new ClipArchiveException("MP4 izvor {$host} je vratio prazan snimak.");
                    }
                }
                $arguments = ['ffmpeg', '-hide_banner', '-loglevel', 'error', '-rw_timeout', '15000000'];
                if ($fastSeek) {
                    array_push($arguments, '-ss', (string) $start);
                }
                array_push($arguments, '-i', $input);
                if (! $fastSeek) {
                    array_push($arguments, '-ss', (string) $start);
                }
                array_push($arguments, '-t', (string) $duration, '-map', '0:v:0', '-map', '0:a?',
                    '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '22',
                    '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', '-y', $output);
                $process = new Process($arguments, $work);
                $process->setTimeout(max(120, min(1800, $duration * 4 + $start / 15)));
                try {
                    $process->run();
                } catch (\Throwable $exception) {
                    if (! $fastSeek) {
                        throw new ClipArchiveException('FFmpeg nije mogao da iseče MP4 snimak.', previous: $exception);
                    }
                }
                $created = $process->isSuccessful() && File::exists($output) && File::size($output) > 0;
                if ($created) {
                    break;
                }
                File::delete($output);
            }

            if (! $created) {
                throw new ClipArchiveException('MP4 klip nije napravljen. Proverite izvorni video i FFmpeg.');
            }

            $path = 'approved-clips/'.$event->id.'/'.Str::uuid().'.mp4';
            $stream = fopen($output, 'rb');
            try {
                if (! $stream || ! Storage::disk('local')->put($path, $stream)) {
                    Storage::disk('local')->delete($path);
                    throw new ClipArchiveException('Isečeni MP4 klip nije sačuvan. Pokušajte ponovo.');
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $this->generatePoster($path, $duration / 2);

            return $path;
        } finally {
            File::deleteDirectory($work);
        }
    }

    public function archive(Event $event, CarbonImmutable $endsAt, int $duration): string
    {
        return $this->archiveInterval($event, $endsAt->subSeconds($duration), $endsAt);
    }

    public function archiveInterval(Event $event, CarbonImmutable $startsAt, CarbonImmutable $endsAt, bool $seekOptimized = false): string
    {
        $playlist = $this->localPlaylist($event->stream_url);
        $segments = $this->segments($playlist);
        $start = (float) $startsAt->format('U.u');
        $end = (float) $endsAt->format('U.u');
        $duration = $end - $start;
        if ($duration <= 0 || $duration > 65535) {
            throw new ClipArchiveException('Trajanje klipa nije ispravno.');
        }
        $selected = $this->availableSegments($segments, $start, $end);

        $work = storage_path('app/clip-exports/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            $concat = [];
            foreach ($selected as $index => $segment) {
                $source = dirname($playlist).DIRECTORY_SEPARATOR.$segment['file'];
                $target = sprintf('segment-%05d.ts', $index);
                if (! File::exists($source) || ! File::copy($source, $work.DIRECTORY_SEPARATOR.$target)) {
                    throw new ClipArchiveException('HLS segment je istekao pre čuvanja klipa. Pokušajte ponovo.');
                }
                $concat[] = "file '{$target}'";
            }

            File::put($work.DIRECTORY_SEPARATOR.'input.txt', implode("\n", $concat)."\n");
            $output = $work.DIRECTORY_SEPARATOR.'clip.mp4';
            $arguments = [
                'ffmpeg', '-hide_banner', '-loglevel', 'error', '-f', 'concat', '-safe', '0',
                '-i', 'input.txt', '-ss', number_format(max(0, $start - $selected[0]['start']), 3, '.', ''),
                '-t', number_format($duration, 3, '.', ''), '-map', '0:v:0', '-map', '0:a?',
                '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '22',
            ];
            if ($seekOptimized) {
                array_push($arguments, '-force_key_frames', 'expr:gte(t,n_forced*1)');
            }
            array_push($arguments, '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', '-y', $output);
            $process = new Process($arguments, $work);
            $process->setTimeout(max(120, min(1800, $duration * 4)));
            try {
                $process->run();
            } catch (\Throwable $exception) {
                throw new ClipArchiveException('FFmpeg nije mogao da obradi izabrani snimak.', previous: $exception);
            }

            if (! $process->isSuccessful() || ! File::exists($output) || File::size($output) === 0) {
                throw new ClipArchiveException('Video fajl nije napravljen. Proverite da li je FFmpeg dostupan.');
            }

            $path = 'approved-clips/'.$event->id.'/'.Str::uuid().'.mp4';
            $stream = fopen($output, 'rb');
            try {
                if (! $stream || ! Storage::disk('local')->put($path, $stream)) {
                    Storage::disk('local')->delete($path);
                    throw new ClipArchiveException('Video fajl nije sačuvan. Pokušajte ponovo.');
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $this->generatePoster($path, $duration / 2);

            return $path;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /** @return array{path: string, cut_in: int, cut_out: int} */
    public function archiveHlsInterval(Event $event, CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        $playlist = $this->localPlaylist($event->stream_url);
        $start = (float) $startsAt->format('U.u');
        $end = (float) $endsAt->format('U.u');
        if ($end <= $start || $end - $start > 65535) {
            throw new ClipArchiveException('Trajanje klipa nije ispravno.');
        }
        $selected = $this->availableSegments($this->segments($playlist), $start, $end);
        $directory = 'approved-clips/'.$event->id.'/'.Str::uuid();
        $target = Storage::disk('local')->path($directory);
        File::ensureDirectoryExists($target);

        try {
            $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-PLAYLIST-TYPE:VOD',
                '#EXT-X-TARGETDURATION:'.(int) ceil(max(array_map(fn (array $segment): float => $segment['end'] - $segment['start'], $selected))),
                '#EXT-X-MEDIA-SEQUENCE:0'];
            $concat = [];
            foreach ($selected as $index => $segment) {
                $name = sprintf('segment-%05d.ts', $index);
                if (! File::copy(dirname($playlist).DIRECTORY_SEPARATOR.$segment['file'], $target.DIRECTORY_SEPARATOR.$name)) {
                    throw new ClipArchiveException('HLS segment je istekao pre čuvanja klipa. Pokušajte ponovo.');
                }
                $lines[] = '#EXT-X-PROGRAM-DATE-TIME:'.CarbonImmutable::createFromTimestamp($segment['start'], 'UTC')->toIso8601String();
                $lines[] = '#EXTINF:'.number_format($segment['end'] - $segment['start'], 3, '.', '').',';
                $lines[] = $name;
                $concat[] = "file '{$name}'";
            }
            $lines[] = '#EXT-X-ENDLIST';
            File::put($target.DIRECTORY_SEPARATOR.'index.m3u8', implode("\n", $lines)."\n");
            File::put($target.DIRECTORY_SEPARATOR.'input.txt', implode("\n", $concat)."\n");
            $this->generatePoster($directory.'/index.m3u8', max(0, ($start + $end) / 2 - $selected[0]['start']));
        } catch (\Throwable $exception) {
            File::deleteDirectory($target);
            throw $exception;
        }

        return [
            'path' => $directory.'/index.m3u8',
            'cut_in' => max(0, (int) round($start - $selected[0]['start'])),
            'cut_out' => max(1, (int) round($end - $selected[0]['start'])),
        ];
    }

    public function deleteArchivedMedia(?string $path): void
    {
        if (! $path) {
            return;
        }
        if (preg_match('~^approved-clips/\d+/[0-9a-f-]+/index\.m3u8$~i', $path)) {
            Storage::disk('local')->deleteDirectory(dirname($path));
        } else {
            Storage::disk('local')->delete($path);
            $poster = Clip::posterPathForVideo($path);
            if ($poster) {
                Storage::disk('local')->delete($poster);
            }
        }
    }

    public function generatePoster(string $videoPath, float $atSeconds): bool
    {
        $posterPath = Clip::posterPathForVideo($videoPath);
        if (! $posterPath || ! Storage::disk('local')->exists($videoPath)) {
            return false;
        }
        if (Storage::disk('local')->exists($posterPath)) {
            return true;
        }

        $hls = str_ends_with($videoPath, '.m3u8');
        $source = Storage::disk('local')->path($hls ? dirname($videoPath).'/input.txt' : $videoPath);
        if (! File::exists($source)) {
            return false;
        }

        $output = Storage::disk('local')->path($posterPath);
        $arguments = ['ffmpeg', '-hide_banner', '-loglevel', 'error'];
        if ($hls) {
            array_push($arguments, '-f', 'concat', '-safe', '0');
        }
        array_push($arguments, '-i', $source, '-ss', number_format(max(0, $atSeconds), 3, '.', ''),
            '-frames:v', '1', '-vf', 'scale=640:-2', '-q:v', '3', '-y', $output);

        $process = new Process($arguments, $hls ? dirname($source) : null);
        $process->setTimeout(30);
        try {
            $process->run();
        } catch (\Throwable) {
            File::delete($output);

            return false;
        }

        if (! $process->isSuccessful() || ! File::exists($output) || File::size($output) === 0) {
            File::delete($output);

            return false;
        }

        return true;
    }

    public function generateRemoteMp4Poster(Clip $clip): bool
    {
        $posterPath = $clip->posterPath();
        $sourceUrl = $clip->source_video_url;
        if ($clip->video_path || ! $posterPath || ! $sourceUrl
            || ! in_array(strtolower((string) parse_url($sourceUrl, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return false;
        }
        if (Storage::disk('local')->exists($posterPath)) {
            return true;
        }

        $output = Storage::disk('local')->path($posterPath);
        $atSeconds = ($clip->cut_in_seconds + $clip->cut_out_seconds) / 2;
        $process = new Process([
            'ffmpeg', '-hide_banner', '-loglevel', 'error',
            '-ss', number_format($atSeconds, 3, '.', ''), '-i', $sourceUrl,
            '-frames:v', '1', '-vf', 'scale=640:-2', '-q:v', '3', '-y', $output,
        ]);
        $process->setTimeout(15);

        try {
            File::ensureDirectoryExists(dirname($output));
            $process->run();
        } catch (\Throwable) {
            File::delete($output);
            Log::warning('clip.mp4_poster_failed', ['clip_id' => $clip->id]);

            return false;
        }

        if (! $process->isSuccessful() || ! File::exists($output) || File::size($output) === 0) {
            File::delete($output);
            Log::warning('clip.mp4_poster_failed', ['clip_id' => $clip->id]);

            return false;
        }

        return true;
    }

    public function trimStoredContext(Clip $clip, int $start, int $end): string
    {
        $path = $clip->context_video_path;
        if (! $path || ! preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f-]+(?:\.mp4|/index\.m3u8)$~i', $path)
            || ! Storage::disk('local')->exists($path) || $start < 0 || $end <= $start || $end - $start > 65535) {
            throw new ClipArchiveException('Izabrani rez nije dostupan.');
        }

        $outputPath = 'approved-clips/'.$clip->event_id.'/'.Str::uuid().'.mp4';
        $output = Storage::disk('local')->path($outputPath);
        File::ensureDirectoryExists(dirname($output));
        $isHls = str_ends_with($path, '.m3u8');
        $input = $isHls ? dirname(Storage::disk('local')->path($path)).DIRECTORY_SEPARATOR.'input.txt' : Storage::disk('local')->path($path);
        $arguments = ['ffmpeg', '-hide_banner', '-loglevel', 'error'];
        if ($isHls) {
            array_push($arguments, '-f', 'concat', '-safe', '0');
        }
        array_push($arguments, '-i', $input,
            '-ss', (string) $start, '-t', (string) ($end - $start), '-map', '0:v:0', '-map', '0:a?',
            '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '22',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', '-y', $output);
        $process = new Process($arguments, $isHls ? dirname($input) : null);
        $process->setTimeout(max(120, min(1800, ($end - $start) * 4)));
        try {
            $process->run();
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($outputPath);
            throw new ClipArchiveException('FFmpeg nije mogao da obradi izabrani rez.', previous: $exception);
        }
        if (! $process->isSuccessful() || ! File::exists($output) || File::size($output) === 0) {
            Storage::disk('local')->delete($outputPath);
            throw new ClipArchiveException('Finalni video nije napravljen.');
        }

        $this->generatePoster($outputPath, ($end - $start) / 2);

        return $outputPath;
    }

    /** @param array<int, array{file: string, start: float, end: float}> $segments
     * @return array<int, array{file: string, start: float, end: float}>
     */
    private function availableSegments(array $segments, float $start, float $end): array
    {
        $selected = array_values(array_filter($segments, fn (array $segment): bool => $segment['end'] > $start && $segment['start'] < $end));
        if ($selected === []) {
            throw new ClipArchiveException('Izabrani deo prenosa više nije u DVR prozoru.');
        }
        $coveredUntil = $start;
        foreach ($selected as $segment) {
            if ($segment['start'] > $coveredUntil + 0.5) {
                throw new ClipArchiveException('Izabrani deo prenosa više nije u DVR prozoru.');
            }
            $coveredUntil = max($coveredUntil, $segment['end']);
        }
        if ($coveredUntil < $end - 0.5) {
            throw new ClipArchiveException('Dodatni snimak posle klipa još nije dostupan.');
        }

        return $selected;
    }

    private function localPlaylist(?string $url): string
    {
        $host = parse_url($url ?? '', PHP_URL_HOST);
        $path = parse_url($url ?? '', PHP_URL_PATH);
        if (! in_array($host, ['127.0.0.1', 'localhost'], true)
            || ! is_string($path)
            || ! preg_match('~^/live-preview/[A-Za-z0-9_-][A-Za-z0-9._-]*/index\.m3u8$~', $path)) {
            throw new ClipArchiveException('Trajno čuvanje trenutno podržava lokalni HLS izvor događaja.');
        }

        $root = realpath(public_path('live-preview'));
        $playlist = realpath(public_path(ltrim($path, '/')));
        if (! $root || ! $playlist || ! str_starts_with($playlist, $root.DIRECTORY_SEPARATOR)) {
            throw new ClipArchiveException('HLS prenos trenutno nije dostupan.');
        }

        return $playlist;
    }

    /** @return array<int, array{file: string, start: float, end: float}> */
    private function segments(string $playlist): array
    {
        $segments = [];
        $start = null;
        $duration = null;
        foreach (File::lines($playlist) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '#EXT-X-PROGRAM-DATE-TIME:')) {
                $start = (float) CarbonImmutable::parse(substr($line, 25))->format('U.u');
            } elseif (preg_match('/^#EXTINF:([\d.]+)/', $line, $matches)) {
                $duration = (float) $matches[1];
            } elseif (preg_match('/^segment_\d+\.ts$/', $line) && $start !== null && $duration !== null) {
                $segments[] = ['file' => $line, 'start' => $start, 'end' => $start + $duration];
                $start = null;
                $duration = null;
            }
        }

        return $segments;
    }
}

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
    public function __construct(private readonly FinalHighlightStorage $finalHighlights) {}

    public function archiveRemoteMp4(Event $event, string $url, float $start, float $end): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $sourcePath = parse_url($url, PHP_URL_PATH);
        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($sourcePath)
            || ! str_ends_with(strtolower($sourcePath), '.mp4') || $start < 0 || $end <= $start || $end - $start > 65535) {
            throw new ClipArchiveException('MP4 izvor ili izabrani rez nisu ispravni.');
        }

        $localRecording = $this->localRecording($event, $url);
        $duration = $end - $start;
        $host = Str::limit((string) (parse_url($url, PHP_URL_HOST) ?: 'izvorni server'), 80);
        $work = storage_path('app/clip-exports/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            $output = $work.DIRECTORY_SEPARATOR.'clip.mp4';
            $created = false;
            foreach ($localRecording ? [true] : [true, false] as $fastSeek) {
                $input = $localRecording ?? $url;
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
                array_push($arguments, '-ss', number_format($start, 3, '.', ''), '-i', $input);
                array_push($arguments, '-t', number_format($duration, 3, '.', ''), '-map', '0:v:0', '-map', '0:a?',
                    '-c', 'copy', '-avoid_negative_ts', 'make_zero', '-movflags', '+faststart', '-y', $output);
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

    public function archive(Event $event, CarbonImmutable $endsAt, float $duration): string
    {
        $alignedEnd = $this->alignPreviewTime($event, (float) $endsAt->format('U.u'));
        $end = CarbonImmutable::createFromTimestamp($alignedEnd, 'UTC');

        return $this->archiveInterval($event, $end->subSeconds($duration), $end);
    }

    public function archiveInterval(Event $event, CarbonImmutable $startsAt, CarbonImmutable $endsAt): string
    {
        $playlist = $this->localPlaylist($event);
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
            $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-PLAYLIST-TYPE:VOD',
                '#EXT-X-TARGETDURATION:'.(int) ceil(max(array_map(fn (array $segment): float => $segment['end'] - $segment['start'], $selected))),
                '#EXT-X-MEDIA-SEQUENCE:0'];
            foreach ($selected as $index => $segment) {
                $source = dirname($playlist).DIRECTORY_SEPARATOR.$segment['file'];
                $target = sprintf('segment-%05d.ts', $index);
                if (! File::exists($source) || ! File::copy($source, $work.DIRECTORY_SEPARATOR.$target)) {
                    throw new ClipArchiveException('HLS segment je istekao pre čuvanja klipa. Pokušajte ponovo.');
                }
                $lines[] = '#EXTINF:'.number_format($segment['end'] - $segment['start'], 3, '.', '').',';
                $lines[] = $target;
            }
            $lines[] = '#EXT-X-ENDLIST';
            File::put($work.DIRECTORY_SEPARATOR.'input.m3u8', implode("\n", $lines)."\n");
            $output = $work.DIRECTORY_SEPARATOR.'clip.mp4';
            $input = $work.DIRECTORY_SEPARATOR.'source.mp4';
            $this->remuxHls($work.DIRECTORY_SEPARATOR.'input.m3u8', $input, max(120, min(1800, (int) ceil($duration * 4))));
            $arguments = [
                'ffmpeg', '-hide_banner', '-loglevel', 'error',
                '-ss', number_format(max(0, $start - $selected[0]['start']), 3, '.', ''), '-i', $input,
                '-t', number_format($duration, 3, '.', ''), '-map', '0:v:0', '-map', '0:a?',
                '-c:v', 'copy', '-c:a', 'copy', '-avoid_negative_ts', 'make_zero', '-movflags', '+faststart', '-y', $output,
            ];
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
        $playlist = $this->localPlaylist($event);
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
        if ($this->finalHighlights->isRemotePath($path)) {
            $this->finalHighlights->delete($path);
            if (preg_match('~event-(\d+)/clip-(\d+)/final-[0-9a-f]{16}\.mp4$~', $path, $matches)) {
                Storage::disk('local')->delete("approved-clips/{$matches[1]}/clip-{$matches[2]}/".basename($path, '.mp4').'.jpg');
            }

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

        $work = storage_path('app/clip-exports/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            $outputPath = 'approved-clips/'.$clip->event_id.'/'.Str::uuid().'.mp4';
            $output = Storage::disk('local')->path($outputPath);
            File::ensureDirectoryExists(dirname($output));
            $isHls = str_ends_with($path, '.m3u8');
            $input = Storage::disk('local')->path($path);
            if ($isHls) {
                $remuxed = $work.DIRECTORY_SEPARATOR.'source.mp4';
                $this->remuxHls($input, $remuxed, max(120, min(1800, ($end - $start) * 4)));
                $input = $remuxed;
            }
            $arguments = ['ffmpeg', '-hide_banner', '-loglevel', 'error'];
            array_push($arguments, '-ss', (string) $start, '-i', $input,
                '-t', (string) ($end - $start), '-map', '0:v:0', '-map', '0:a?',
                '-c:v', 'copy',
                '-c:a', 'copy', '-avoid_negative_ts', 'make_zero', '-movflags', '+faststart', '-y', $output);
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
        } finally {
            File::deleteDirectory($work);
        }
    }

    public function trimFinishedClip(Clip $clip, float $start, float $end): string
    {
        $path = $clip->video_path;
        $isRemote = $this->finalHighlights->isRemotePath($path);
        if (! $path || (! $isRemote && ! preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f-]+\.mp4$~i', $path))
            || (! $isRemote && ! Storage::disk('local')->exists($path))
            || $start < 0 || $end <= $start || $end > $clip->duration_seconds) {
            throw new ClipArchiveException('Finalni video ili izabrani rez nisu dostupni.');
        }

        $work = storage_path('app/clip-exports/'.Str::uuid());
        File::ensureDirectoryExists($work);
        $outputPath = 'approved-clips/'.$clip->event_id.'/'.Str::uuid().'.mp4';

        try {
            $input = $isRemote ? $work.DIRECTORY_SEPARATOR.'source.mp4' : Storage::disk('local')->path($path);
            if ($isRemote) {
                $this->finalHighlights->download($path, $input);
            }
            $output = Storage::disk('local')->path($outputPath);
            File::ensureDirectoryExists(dirname($output));
            $process = new Process([
                'ffmpeg', '-hide_banner', '-loglevel', 'error', '-ss', number_format($start, 3, '.', ''), '-i', $input,
                '-t', number_format($end - $start, 3, '.', ''), '-map', '0:v:0', '-map', '0:a?',
                '-c', 'copy', '-avoid_negative_ts', 'make_zero',
                '-movflags', '+faststart', '-y', $output,
            ]);
            $process->setTimeout(max(120, min(1800, ($end - $start) * 4)));
            $process->run();
            if (! $process->isSuccessful() || ! File::exists($output) || File::size($output) === 0) {
                throw new ClipArchiveException('Skraćeni video nije napravljen.');
            }

            $this->generatePoster($outputPath, ($end - $start) / 2);

            return $outputPath;
        } catch (\Throwable $exception) {
            $this->deleteArchivedMedia($outputPath);
            throw $exception;
        } finally {
            File::deleteDirectory($work);
        }
    }

    private function localRecording(Event $event, string $url): ?string
    {
        if ($url !== route('operator.events.recording', $event)) {
            return null;
        }

        $path = Storage::disk('local')->path($event->recordingPath());
        if (! is_file($path)) {
            throw new ClipArchiveException('Sačuvani snimak događaja trenutno nije dostupan.');
        }

        return $path;
    }

    private function remuxHls(string $source, string $output, int $timeout): void
    {
        $process = new Process([
            'ffmpeg', '-hide_banner', '-loglevel', 'error', '-i', $source,
            '-map', '0:v:0', '-map', '0:a?', '-c', 'copy', '-movflags', '+faststart', '-y', $output,
        ]);
        $process->setTimeout($timeout);

        try {
            $process->mustRun();
        } catch (\Throwable $exception) {
            File::delete($output);
            throw new ClipArchiveException('Izvor nije moguće prepakovati u MP4 bez ponovnog kodiranja.', previous: $exception);
        }
    }

    private function alignPreviewTime(Event $event, float $previewTime): float
    {
        $originalPlaylist = $this->localPlaylist($event);
        $previewPath = parse_url($event->stream_url ?? '', PHP_URL_PATH);
        $previewPlaylist = is_string($previewPath) ? realpath(public_path(ltrim($previewPath, '/'))) : false;
        if (! $previewPlaylist || $previewPlaylist === $originalPlaylist) {
            return $previewTime;
        }

        $previewSegment = null;
        foreach ($this->segments($previewPlaylist) as $segment) {
            if ($segment['start'] <= $previewTime && $segment['end'] >= $previewTime) {
                $previewSegment = $segment;
                break;
            }
        }
        if ($previewSegment === null) {
            throw new ClipArchiveException('Izabrani kadar više nije u proxy DVR prozoru.');
        }

        $previewPackets = $this->segmentTiming(dirname($previewPlaylist).'/'.$previewSegment['file']);
        foreach ($this->segments($originalPlaylist) as $segment) {
            if (abs($segment['start'] - $previewSegment['start']) > 6) {
                continue;
            }
            $originalPackets = $this->segmentTiming(dirname($originalPlaylist).'/'.$segment['file']);
            $offsets = [];
            foreach ($originalPackets['audio'] as $hash => $originalPts) {
                if (! isset($previewPackets['audio'][$hash])) {
                    continue;
                }

                $originalTime = $segment['start'] + $originalPts - $originalPackets['video_start'];
                $proxyTime = $previewSegment['start'] + $previewPackets['audio'][$hash] - $previewPackets['video_start'];
                $offsets[] = $originalTime - $proxyTime;
            }
            if (count($offsets) >= 3 && max($offsets) - min($offsets) < 0.04) {
                sort($offsets);

                return $previewTime + $offsets[intdiv(count($offsets), 2)];
            }
        }

        throw new ClipArchiveException('Proxy i originalni snimak nisu mogli da se vremenski usklade.');
    }

    /** @return array{video_start: float, audio: array<string, float>} */
    private function segmentTiming(string $segment): array
    {
        $video = new Process(['ffprobe', '-v', 'error', '-select_streams', 'v:0', '-show_packets', '-show_entries', 'packet=pts_time', '-of', 'json', $segment]);
        $audio = new Process(['ffprobe', '-v', 'error', '-select_streams', 'a:0', '-show_packets', '-show_data_hash', 'md5', '-show_entries', 'packet=pts_time,data_hash', '-of', 'json', $segment]);
        try {
            $video->mustRun();
            $audio->mustRun();
            $videoPackets = json_decode($video->getOutput(), true, flags: JSON_THROW_ON_ERROR)['packets'] ?? [];
            $audioPackets = json_decode($audio->getOutput(), true, flags: JSON_THROW_ON_ERROR)['packets'] ?? [];
        } catch (\Throwable $exception) {
            throw new ClipArchiveException('Vremenske oznake HLS segmenta nisu dostupne.', previous: $exception);
        }

        $videoStart = null;
        foreach ($videoPackets as $packet) {
            if (isset($packet['pts_time'])) {
                $videoStart = min($videoStart ?? INF, (float) $packet['pts_time']);
            }
        }
        if ($videoStart === null) {
            throw new ClipArchiveException('HLS segment nema video kadar.');
        }

        $audioHashes = [];
        foreach ($audioPackets as $packet) {
            if (isset($packet['pts_time'], $packet['data_hash'])) {
                $audioHashes[$packet['data_hash']] = (float) $packet['pts_time'];
            }
        }

        return ['video_start' => $videoStart, 'audio' => $audioHashes];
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

    private function localPlaylist(Event $event): string
    {
        $url = $event->stream_url;
        $host = parse_url($url ?? '', PHP_URL_HOST);
        $path = parse_url($url ?? '', PHP_URL_PATH);
        $previewHost = parse_url((string) config('services.streamcut.preview_base_url'), PHP_URL_HOST);
        if (! in_array($host, array_filter(['127.0.0.1', 'localhost', $previewHost]), true)
            || ! is_string($path)
            || ! preg_match('~^/live-preview/[A-Za-z0-9_-][A-Za-z0-9._-]*/(?:full-)?index\.m3u8$~', $path)) {
            throw new ClipArchiveException('Trajno čuvanje trenutno podržava lokalni HLS izvor događaja.');
        }

        $root = realpath(public_path('live-preview'));
        $playlist = realpath(public_path(ltrim($path, '/')));
        if (! $root || ! $playlist || ! str_starts_with($playlist, $root.DIRECTORY_SEPARATOR)) {
            throw new ClipArchiveException('HLS prenos trenutno nije dostupan.');
        }

        $sourcePath = basename(dirname($path));
        if ($event->streamcut_source_path === $sourcePath) {
            $originalRoot = realpath(storage_path('app/private/stream-originals'));
            $originalPlaylist = realpath(storage_path('app/private/stream-originals/'.$sourcePath.'/index.m3u8'));
            if ($originalRoot && $originalPlaylist && str_starts_with($originalPlaylist, $originalRoot.DIRECTORY_SEPARATOR)) {
                return $originalPlaylist;
            }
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
            } elseif (preg_match('/^(segment_\d+\.ts)(?:\?v=[A-Za-z0-9]+)?$/', $line, $matches)
                && $start !== null && $duration !== null) {
                $segments[] = ['file' => $matches[1], 'start' => $start, 'end' => $start + $duration];
                $start = null;
                $duration = null;
            }
        }

        return $segments;
    }
}

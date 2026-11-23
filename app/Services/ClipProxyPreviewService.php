<?php

namespace App\Services;

use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class ClipProxyPreviewService
{
    /** @return array{path: string, cut_offset: float} */
    public function ensure(Clip $clip): array
    {
        $highlight = $clip->streamcutHighlight?->payload;
        if (! is_array($highlight) || empty($highlight['inUtc']) || empty($highlight['outUtc']) || ! $clip->context_video_path) {
            throw new ClipArchiveException('Proxy prikaz za ovaj klip nije dostupan.');
        }

        $start = (float) CarbonImmutable::parse($highlight['inUtc'])->subSeconds($clip->event->fineCutBeforeSeconds())->format('U.u');
        $end = (float) CarbonImmutable::parse($highlight['outUtc'])->addSeconds($clip->event->fineCutAfterSeconds())->format('U.u');
        $key = substr(hash('sha256', $clip->context_video_path.'|'.$start.'|'.$end), 0, 24);
        $directory = "clip-proxies/{$clip->event_id}/{$clip->id}/{$key}";
        $manifest = $directory.'/index.m3u8';
        $metadata = $directory.'/metadata.json';

        return Cache::lock('clip-proxy-'.$clip->id, 300)->block(30, function () use ($clip, $start, $end, $directory, $manifest, $metadata): array {
            if (Storage::disk('local')->exists($manifest) && Storage::disk('local')->exists($metadata)) {
                $saved = json_decode(Storage::disk('local')->get($metadata), true);
                if (is_array($saved) && isset($saved['cut_offset'])) {
                    return ['path' => $manifest, 'cut_offset' => (float) $saved['cut_offset']];
                }
            }

            $target = Storage::disk('local')->path($directory);
            File::ensureDirectoryExists($target);
            try {
                $playlist = $this->previewPlaylist($clip);
                $segments = $this->selectedSegments($playlist, $start, $end);
                $lines = [
                    '#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-PLAYLIST-TYPE:VOD',
                    '#EXT-X-TARGETDURATION:'.(int) ceil(max(array_column($segments, 'duration'))),
                    '#EXT-X-MEDIA-SEQUENCE:0',
                ];

                foreach ($segments as $index => $segment) {
                    $name = sprintf('segment-%05d.ts', $index);
                    if (! File::copy(dirname($playlist).DIRECTORY_SEPARATOR.$segment['file'], $target.DIRECTORY_SEPARATOR.$name)) {
                        throw new ClipArchiveException('Proxy segment više nije dostupan.');
                    }
                    if ($segment['discontinuity'] && $index > 0) {
                        $lines[] = '#EXT-X-DISCONTINUITY';
                    }
                    $lines[] = '#EXT-X-PROGRAM-DATE-TIME:'.CarbonImmutable::createFromTimestamp($segment['start'], 'UTC')->toIso8601String();
                    $lines[] = '#EXTINF:'.number_format($segment['duration'], 3, '.', '').',';
                    $lines[] = $name;
                }
                $lines[] = '#EXT-X-ENDLIST';

                $proxyCutIn = $start - $segments[0]['start'] + $clip->event->fineCutBeforeSeconds();
                $offset = (float) $clip->context_cut_in_seconds - $proxyCutIn;
                Storage::disk('local')->put($manifest, implode("\n", $lines)."\n");
            } catch (ClipArchiveException $exception) {
                $this->transcodeContext($clip, $target);
                $offset = 0.0;
            }
            Storage::disk('local')->put($metadata, json_encode(['cut_offset' => $offset], JSON_THROW_ON_ERROR));

            return ['path' => $manifest, 'cut_offset' => $offset];
        });
    }

    private function transcodeContext(Clip $clip, string $target): void
    {
        $path = $clip->context_video_path;
        if (! preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f-]+/(?:index\.m3u8|[^/]+\.mp4)$~i', $path)
            || ! Storage::disk('local')->exists($path)) {
            throw new ClipArchiveException('Sačuvani kontekst za proxy nije dostupan.');
        }

        $process = new Process([
            'ffmpeg', '-hide_banner', '-loglevel', 'error', '-y',
            '-i', Storage::disk('local')->path($path),
            '-vf', 'scale=-2:720', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '28',
            '-c:a', 'aac', '-b:a', '96k', '-f', 'hls', '-hls_time', '2',
            '-hls_playlist_type', 'vod', '-hls_segment_filename', $target.'/segment-%05d.ts',
            $target.'/index.m3u8',
        ]);
        $process->setTimeout(240);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new ClipArchiveException('Proxy prikaz nije moguće pripremiti.');
        }
    }

    private function previewPlaylist(Clip $clip): string
    {
        $url = $clip->event->stream_url;
        $path = is_string($url) ? parse_url($url, PHP_URL_PATH) : null;
        if (! is_string($path) || ! preg_match('~^/live-preview/[a-zA-Z0-9_-]+/index\.m3u8$~', $path)) {
            throw new ClipArchiveException('Proxy prenos za ovaj klip nije dostupan.');
        }

        $root = realpath(public_path('live-preview'));
        $playlist = realpath(public_path(ltrim($path, '/')));
        if (! $root || ! $playlist || ! str_starts_with($playlist, $root.DIRECTORY_SEPARATOR)) {
            throw new ClipArchiveException('Proxy prenos za ovaj klip nije dostupan.');
        }

        return $playlist;
    }

    /** @return array<int, array{file: string, start: float, duration: float, discontinuity: bool}> */
    private function selectedSegments(string $playlist, float $start, float $end): array
    {
        $segments = [];
        $duration = null;
        $timestamp = null;
        $discontinuity = false;

        foreach (File::lines($playlist) as $line) {
            $line = trim($line);
            if ($line === '#EXT-X-DISCONTINUITY') {
                $discontinuity = true;
            } elseif (str_starts_with($line, '#EXT-X-PROGRAM-DATE-TIME:')) {
                $timestamp = (float) CarbonImmutable::parse(substr($line, 25))->format('U.u');
            } elseif (preg_match('/^#EXTINF:([0-9.]+)/', $line, $matches)) {
                $duration = (float) $matches[1];
            } elseif (preg_match('/^(?:segment|backfill)_[a-zA-Z0-9_.-]+\.ts$/', $line) && $timestamp !== null && $duration !== null) {
                if ($timestamp + $duration > $start && $timestamp < $end) {
                    $segments[] = ['file' => $line, 'start' => $timestamp, 'duration' => $duration, 'discontinuity' => $discontinuity];
                }
                $timestamp = null;
                $duration = null;
                $discontinuity = false;
            }
        }

        if ($segments === [] || $segments[0]['start'] > $start + 0.5 || end($segments)['start'] + end($segments)['duration'] < $end - 0.5) {
            throw new ClipArchiveException('Proxy deo prenosa više nije dostupan.');
        }

        for ($index = 1; $index < count($segments); $index++) {
            if ($segments[$index]['start'] > $segments[$index - 1]['start'] + $segments[$index - 1]['duration'] + 0.5) {
                throw new ClipArchiveException('Proxy deo prenosa nije potpun.');
            }
        }

        return $segments;
    }
}

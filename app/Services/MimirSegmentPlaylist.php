<?php

namespace App\Services;

use App\Exceptions\MimirSegmentException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MimirSegmentPlaylist
{
    public function __construct(private readonly MimirSegmentDownloader $downloader) {}

    public function urlFor(string $recordingId): string
    {
        return rtrim((string) config('services.streamcut.preview_base_url'), '/')
            .'/'.$this->directoryName($recordingId).'/index.m3u8';
    }

    /** @param array<int, array{id: int, url: string}> $segments
     * @return array{playlist_url: string, added: int, total: int}
     */
    public function ingest(string $recordingId, array $segments, bool $finish = false, ?string $eventStartUtc = null): array
    {
        $directory = public_path('live-preview/'.$this->directoryName($recordingId));
        File::ensureDirectoryExists($directory);
        $lock = fopen($directory.'/.ingest.lock', 'c+');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new MimirSegmentException('Lista segmenata je trenutno zauzeta.');
        }

        try {
            return $this->ingestLocked($recordingId, $directory, $segments, $finish, $eventStartUtc);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @param array<int, array{id: int, url: string}> $incoming
     * @return array{playlist_url: string, added: int, total: int}
     */
    private function ingestLocked(string $recordingId, string $directory, array $incoming, bool $finish, ?string $eventStartUtc): array
    {
        $metadata = $directory.'/segments.json';
        $state = File::exists($metadata)
            ? json_decode((string) File::get($metadata), true)
            : ['segments' => [], 'finished' => false];
        if (! is_array($state) || ! is_array($state['segments'] ?? null)) {
            throw new MimirSegmentException('Podaci postojeće liste su oštećeni.');
        }
        $hasRevision = isset($state['revision']);
        $state['revision'] ??= Str::random(12);
        $storedAnchor = $state['event_start'] ?? null;
        if ($storedAnchor !== null && $eventStartUtc !== null && $storedAnchor !== $eventStartUtc) {
            throw new MimirSegmentException('UTC početak ovog snimka se razlikuje od već sačuvanog.');
        }
        $originalCount = count($state['segments']);

        $known = [];
        foreach ($state['segments'] as $segment) {
            $known[$segment['id']] = $segment;
        }
        usort($incoming, fn (array $a, array $b): int => $a['id'] <=> $b['id']);
        $new = [];
        $lastId = $state['segments'] === [] ? null : end($state['segments'])['id'];
        foreach ($incoming as $segment) {
            $id = $segment['id'];
            if (isset($known[$id])) {
                if ($known[$id]['url'] !== $segment['url'] || ! File::exists($directory.'/'.$known[$id]['file'])) {
                    throw new MimirSegmentException('Ponovljeni segment ima drugu adresu ili nedostaje fajl.');
                }

                continue;
            }
            if (isset($new[$id]) && $new[$id]['url'] !== $segment['url']) {
                throw new MimirSegmentException('Paket sadrži dva različita segmenta sa istim ID-jem.');
            }
            $new[$id] = $segment;
        }
        if (($state['finished'] ?? false) && $new !== []) {
            throw new MimirSegmentException('Završeni prenos ne može da dobije nove segmente.');
        }
        if ($lastId !== null && $new !== [] && array_key_first($new) !== $lastId + 1) {
            throw new MimirSegmentException('Nedostaje segment između prethodnog i novog paketa.');
        }
        $expected = $lastId === null ? null : $lastId + 1;
        foreach (array_keys($new) as $id) {
            if ($expected !== null && $id !== $expected) {
                throw new MimirSegmentException('Paket preskače jedan ili više TS segmenata.');
            }
            $expected = $id + 1;
        }
        if ($new === [] && $hasRevision && ($storedAnchor !== null || $eventStartUtc === null)
            && (! $finish || ($state['finished'] ?? false))
            && File::exists($directory.'/index.m3u8')) {
            return ['playlist_url' => $this->urlFor($recordingId), 'added' => 0, 'total' => $originalCount];
        }
        $previous = $state['segments'] === [] ? null : end($state['segments']);
        $receivedAt = CarbonImmutable::now('UTC');
        $downloaded = [];
        $requests = [];
        foreach ($new as $segment) {
            $requests[] = [
                'id' => $segment['id'], 'url' => $segment['url'],
                'path' => $directory.'/.'.Str::random(12).'.part',
            ];
        }
        try {
            $timings = [];
            foreach (array_chunk($requests, 20) as $batch) {
                $timings += $this->downloader->downloadMany($batch);
            }
            foreach ($requests as $request) {
                $id = $request['id'];
                $file = sprintf('segment_%06d.ts', $id);
                $temporary = $request['path'];
                if (! File::exists($temporary) || File::size($temporary) === 0 || ! File::move($temporary, $directory.'/'.$file)) {
                    throw new MimirSegmentException('TS segment nije sačuvan.');
                }
                $downloaded[] = [
                    'id' => $id,
                    'url' => $request['url'],
                    'file' => $file,
                    'duration' => $timings[$id]['duration'],
                    'start_time' => $timings[$id]['start_time'],
                    'pts_source' => 'packet',
                ];
            }
        } finally {
            foreach ($requests as $request) {
                File::delete($request['path']);
            }
        }

        $firstUtc = $previous === null
            ? $receivedAt->subSeconds(array_sum(array_column($downloaded, 'duration')))
            : null;
        foreach ($downloaded as $segment) {
            $gap = $previous === null ? 0.0
                : $segment['start_time'] - ($previous['start_time'] + $previous['duration']);
            $segment['discontinuity'] = $previous !== null && abs($gap) > 1;
            $utc = $previous === null ? $firstUtc
                : CarbonImmutable::parse($previous['utc'])->addMilliseconds((int) round(($previous['duration'] + max(0, $gap)) * 1000));
            $segment['utc'] = $utc->utc()->format('Y-m-d\TH:i:s.v\Z');
            $state['segments'][] = $segment;
            $previous = $segment;
        }

        $anchor = $eventStartUtc ?? $storedAnchor;
        if ($anchor !== null && $state['segments'] !== []) {
            if ($state['segments'][0]['id'] !== 0) {
                throw new MimirSegmentException('UTC početak zahteva TS segment sa ID-jem 0.');
            }
            $needsRebase = $storedAnchor === null;
            if ($needsRebase) {
                foreach ($state['segments'] as &$segment) {
                    if (($segment['pts_source'] ?? null) !== 'packet') {
                        $timing = $this->downloader->probe($directory.'/'.$segment['file']);
                        $segment['start_time'] = $timing['start_time'];
                        $segment['duration'] = $timing['duration'];
                        $segment['pts_source'] = 'packet';
                    }
                }
                unset($segment);
            }

            $base = CarbonImmutable::parse($anchor)->utc();
            for ($index = $needsRebase ? 0 : $originalCount; $index < count($state['segments']); $index++) {
                $segment = &$state['segments'][$index];
                $previous = $index === 0 ? null : $state['segments'][$index - 1];
                $gap = $previous === null ? 0.0
                    : $segment['start_time'] - ($previous['start_time'] + $previous['duration']);
                $segment['discontinuity'] = $previous !== null && abs($gap) > 1;
                $utc = $previous === null
                    ? $base
                    : CarbonImmutable::parse($previous['utc'])->addMilliseconds(
                        (int) round(($previous['duration'] + max(0, $gap)) * 1000)
                    );
                $segment['utc'] = $utc->format('Y-m-d\TH:i:s.v\Z');
                unset($segment);
            }
            $state['event_start'] = $base->format('Y-m-d\TH:i:s.v\Z');
        }

        $state['finished'] = ($state['finished'] ?? false) || $finish;
        if ($state['segments'] !== []) {
            File::replace($metadata, json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            File::replace($directory.'/index.m3u8', $this->render($state));
        }

        return ['playlist_url' => $this->urlFor($recordingId), 'added' => count($downloaded), 'total' => count($state['segments'])];
    }

    private function directoryName(string $recordingId): string
    {
        return 'mimir-'.substr(hash('sha256', $recordingId), 0, 24);
    }

    private function render(array $state): string
    {
        $lines = [
            '#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-PLAYLIST-TYPE:EVENT',
            '#EXT-X-TARGETDURATION:6',
            '#EXT-X-MEDIA-SEQUENCE:'.$state['segments'][0]['id'],
        ];
        foreach ($state['segments'] as $segment) {
            if ($segment['discontinuity']) {
                $lines[] = '#EXT-X-DISCONTINUITY';
            }
            $lines[] = '#EXT-X-PROGRAM-DATE-TIME:'.$segment['utc'];
            $lines[] = '#EXTINF:'.number_format($segment['duration'], 3, '.', '').',';
            $lines[] = $segment['file'].'?v='.$state['revision'];
        }
        if ($state['finished']) {
            $lines[] = '#EXT-X-ENDLIST';
        }

        return implode("\n", $lines)."\n";
    }
}

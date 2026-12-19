<?php

namespace App\Services;

use App\Models\Stream;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class SrtDvrManager
{
    public function __construct(private SrtDvrStorageBox $storageBox) {}

    public function streamForPort(int $port): ?Stream
    {
        $path = SrtPortMonitor::FEEDS[$port]['path'] ?? null;

        return $path === null ? null : Stream::query()->where('protocol', 'srt')->get()
            ->first(fn (Stream $stream) => $stream->srtPath() === $path);
    }

    /** @return array{preview_seconds: int, full_preview_seconds: int, recording: bool, active_session: array<string, mixed>|null, archives: array<int, array<string, mixed>>} */
    public function overview(int $port): array
    {
        $path = $this->pathForPort($port);

        return Cache::remember('srt-dvr-overview-'.$port, 10, function () use ($port, $path): array {
            $activeId = $this->activeId($port);
            $archives = [];
            foreach (glob($this->portDirectory($port).'/*/metadata.json') ?: [] as $metadataPath) {
                $metadata = $this->readJson($metadataPath);
                if (! is_string($metadata['id'] ?? null) || ! Str::isUuid($metadata['id'])) {
                    continue;
                }

                $directory = dirname($metadataPath);
                $bytes = 0;
                $transferBytes = 0;
                foreach (File::files($directory) as $file) {
                    $bytes += $file->getSize();
                    if ($file->getFilename() !== 'sync-status.json') {
                        $transferBytes += $file->getSize();
                    }
                }
                $destination = $metadata['destination'] ?? 'local';
                $syncState = $this->readJson($directory.'/sync-status.json')['state'] ?? null;
                $recordedSeconds = $this->playlistSeconds($directory.'/seed-index.m3u8') + $this->playlistSeconds($directory.'/index.m3u8');
                $archives[] = $metadata + [
                    'seconds' => $recordedSeconds,
                    'size_bytes' => $bytes,
                    'is_current' => $metadata['id'] === $activeId,
                    'destination' => $destination,
                    'sync_state' => $syncState,
                    'sync_percent' => $destination === 'storage_box'
                        ? ($syncState === 'complete' ? 100.0 : ($recordedSeconds > 0 ? $this->storageBox->progressPercent($port, $metadata['id'], $transferBytes) : null))
                        : null,
                ];
            }

            usort($archives, fn (array $first, array $second): int => strcmp($second['started_at'] ?? '', $first['started_at'] ?? ''));
            $process = new Process(['systemctl', 'is-active', '--quiet', 'cliperquick-srt-archive@'.$port.'.service'], base_path());
            $process->setTimeout(2);
            try {
                $process->run();
                $isRecording = $process->isSuccessful();
            } catch (\Throwable) {
                $isRecording = false;
            }

            return [
                'preview_seconds' => $this->playlistSeconds(public_path('live-preview/'.$path.'/index.m3u8')),
                'full_preview_seconds' => $this->playlistSeconds(public_path('live-preview/'.$path.'/full-index.m3u8')),
                'recording' => $activeId !== null && $isRecording,
                'active_session' => collect($archives)->firstWhere('is_current', true),
                'archives' => array_slice($archives, 0, 5),
            ];
        });
    }

    public function start(int $port, string $destination): void
    {
        $this->pathForPort($port);
        if (! in_array($destination, ['local', 'storage_box'], true)) {
            throw new RuntimeException('Nepoznata lokacija za DVR.');
        }

        Cache::lock('srt-dvr-control-'.$port, 120)->block(5, function () use ($port, $destination): void {
            $stream = $this->streamForPort($port);
            if ($stream === null) {
                throw new RuntimeException('Ovaj port nema povezan SRT stream.');
            }

            $active = $this->activeSession($port);
            if ($active !== null && ($active['destination'] ?? 'local') !== $destination) {
                if (($active['destination'] ?? 'local') !== 'local' || $destination !== 'storage_box') {
                    throw new RuntimeException('Lokacija aktivnog DVR-a ne može se promeniti na lokalnu.');
                }

                $this->storageBox->prepare($port, $active['id']);
                $active['destination'] = 'storage_box';
                $this->writeJson($this->sessionDirectory($port, $active['id']).'/metadata.json', $active);
            }

            if ($active === null) {
                $id = (string) Str::uuid();
                if ($destination === 'storage_box') {
                    $this->storageBox->prepare($port, $id);
                }
                $directory = $this->sessionDirectory($port, $id);
                File::ensureDirectoryExists($directory);
                $this->writeJson($directory.'/metadata.json', [
                    'id' => $id,
                    'port' => $port,
                    'title' => $stream->name,
                    'destination' => $destination,
                    'started_at' => now('UTC')->toIso8601String(),
                    'stopped_at' => null,
                ]);
                $this->preserveAvailablePreview($port, $id);
                $this->writeJson($this->activePath($port), ['id' => $id]);
            }

            try {
                if ($destination === 'storage_box') {
                    $this->control($port, 'start-sync');
                }
                $this->control($port, 'start');
            } finally {
                Cache::forget('srt-dvr-overview-'.$port);
            }
        });
    }

    public function stop(int $port): void
    {
        $this->pathForPort($port);
        Cache::lock('srt-dvr-control-'.$port, 30)->block(5, function () use ($port): void {
            $id = $this->activeId($port);
            $playlistPath = $id === null ? null : $this->sessionDirectory($port, $id).'/index.m3u8';
            $playlistBeforeStop = $playlistPath !== null && is_file($playlistPath) ? File::get($playlistPath) : null;
            $this->control($port, 'stop');
            if ($id !== null) {
                $playlistAfterStop = is_file($playlistPath) ? File::get($playlistPath) : '';
                if ($playlistBeforeStop !== null && strlen($playlistAfterStop) < strlen($playlistBeforeStop)) {
                    File::put($playlistPath, $playlistBeforeStop);
                    $playlistAfterStop = $playlistBeforeStop;
                }
                if ($playlistAfterStop !== '' && ! str_contains($playlistAfterStop, '#EXT-X-ENDLIST')) {
                    File::append($playlistPath, "\n#EXT-X-ENDLIST\n");
                }
                $metadataPath = $this->sessionDirectory($port, $id).'/metadata.json';
                $metadata = $this->readJson($metadataPath);
                if ($metadata !== null) {
                    $metadata['stopped_at'] = now('UTC')->toIso8601String();
                    $this->writeJson($metadataPath, $metadata);
                    if (($metadata['destination'] ?? 'local') === 'storage_box') {
                        $this->control($port, 'start-sync');
                    }
                }
                File::delete($this->activePath($port));
            }
            Cache::forget('srt-dvr-overview-'.$port);
        });
    }

    /** @return array<string, mixed>|null */
    public function activeSession(int $port): ?array
    {
        $id = $this->activeId($port);

        return $id === null ? null : $this->readJson($this->sessionDirectory($port, $id).'/metadata.json');
    }

    public function archiveFile(int $port, string $session, string $file): ?string
    {
        $this->pathForPort($port);
        if (! Str::isUuid($session) || ! preg_match('/^(?:index\.m3u8|segment_(?:seed_)?\d+\.ts)$/', $file)) {
            return null;
        }

        $path = $this->sessionDirectory($port, $session).'/'.$file;

        if ($file === 'index.m3u8' && ! is_file($path)) {
            $path = $this->sessionDirectory($port, $session).'/seed-index.m3u8';
        }

        return is_file($path) ? $path : null;
    }

    public function archivePlaylist(int $port, string $session): ?string
    {
        if ($this->archiveFile($port, $session, 'index.m3u8') === null) {
            return null;
        }

        $directory = $this->sessionDirectory($port, $session);
        $seed = is_file($directory.'/seed-index.m3u8') ? File::get($directory.'/seed-index.m3u8') : '';
        $live = is_file($directory.'/index.m3u8') ? File::get($directory.'/index.m3u8') : '';
        $targetDuration = 2;
        foreach ([$seed, $live] as $playlist) {
            if (preg_match('/#EXT-X-TARGETDURATION:(\d+)/', $playlist, $matches)) {
                $targetDuration = max($targetDuration, (int) $matches[1]);
            }
        }

        $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:'.$targetDuration, '#EXT-X-MEDIA-SEQUENCE:0', '#EXT-X-PLAYLIST-TYPE:EVENT'];
        foreach ([$seed, $live] as $index => $playlist) {
            if ($playlist === '') {
                continue;
            }
            if ($index === 1 && $seed !== '' && preg_match('/^segment_\d+\.ts$/m', $playlist)) {
                $lines[] = '#EXT-X-DISCONTINUITY';
            }
            foreach (explode("\n", $playlist) as $line) {
                $line = trim($line);
                if (preg_match('/^(?:#EXTINF:|#EXT-X-PROGRAM-DATE-TIME:|#EXT-X-DISCONTINUITY$|segment_(?:seed_)?\d+\.ts$)/', $line)) {
                    $lines[] = $line;
                }
            }
        }

        if (($this->readJson($directory.'/metadata.json')['stopped_at'] ?? null) !== null) {
            $lines[] = '#EXT-X-ENDLIST';
        }

        return implode("\n", $lines)."\n";
    }

    public function playlistSeconds(string $playlist): int
    {
        if (! is_file($playlist)) {
            return 0;
        }

        $seconds = 0.0;
        foreach (File::lines($playlist) as $line) {
            if (preg_match('/^#EXTINF:([\d.]+)/', trim($line), $matches)) {
                $seconds += (float) $matches[1];
            }
        }

        return (int) round($seconds);
    }

    public function preserveAvailablePreview(int $port, string $session): void
    {
        if (! Str::isUuid($session)) {
            throw new RuntimeException('Neispravna DVR sesija.');
        }

        $directory = $this->sessionDirectory($port, $session);
        File::ensureDirectoryExists($directory);
        $previewDirectory = public_path('live-preview/'.$this->pathForPort($port));
        $source = is_file($previewDirectory.'/full-index.m3u8')
            ? $previewDirectory.'/full-index.m3u8'
            : $previewDirectory.'/index.m3u8';
        if (! is_file($source)) {
            return;
        }

        $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:2'];
        $pending = [];
        $sequence = 0;
        $missing = false;
        foreach (File::lines($source) as $rawLine) {
            $line = trim($rawLine);
            if (preg_match('/^#EXT-X-TARGETDURATION:(\d+)/', $line, $matches)) {
                $lines[2] = '#EXT-X-TARGETDURATION:'.$matches[1];
            } elseif (preg_match('/^(?:#EXTINF:|#EXT-X-PROGRAM-DATE-TIME:|#EXT-X-DISCONTINUITY$)/', $line)) {
                $pending[] = $line;
            } elseif (preg_match('/^segment_\d+\.ts$/', $line)) {
                $original = $previewDirectory.'/'.$line;
                if (! is_file($original)) {
                    $pending = [];
                    $missing = true;

                    continue;
                }
                $name = sprintf('segment_seed_%06d.ts', $sequence++);
                if (! @link($original, $directory.'/'.$name) && ! File::copy($original, $directory.'/'.$name)) {
                    throw new RuntimeException('Postojeći DVR segment nije moguće sačuvati.');
                }
                if ($missing) {
                    $lines[] = '#EXT-X-DISCONTINUITY';
                    $missing = false;
                }
                array_push($lines, ...$pending);
                $lines[] = $name;
                $pending = [];
            }
        }

        if ($sequence > 0) {
            File::put($directory.'/seed-index.m3u8', implode("\n", $lines)."\n");
        }
    }

    private function pathForPort(int $port): string
    {
        return SrtPortMonitor::FEEDS[$port]['path'] ?? throw new RuntimeException('Nepoznat SRT port.');
    }

    private function portDirectory(int $port): string
    {
        return storage_path('app/private/srt-archives/'.$port);
    }

    private function sessionDirectory(int $port, string $id): string
    {
        return $this->portDirectory($port).'/'.$id;
    }

    private function activePath(int $port): string
    {
        return $this->portDirectory($port).'/active.json';
    }

    private function activeId(int $port): ?string
    {
        $id = $this->readJson($this->activePath($port))['id'] ?? null;

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    /** @return array<string, mixed>|null */
    private function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $value = json_decode(File::get($path), true);

        return is_array($value) ? $value : null;
    }

    /** @param  array<string, mixed>  $value */
    private function writeJson(string $path, array $value): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    }

    protected function control(int $port, string $action): void
    {
        $process = new Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/cliper-srt-archive', (string) $port, $action], base_path());
        $process->setTimeout(20);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Upravljanje DVR servisom nije uspelo.');
        }
    }
}

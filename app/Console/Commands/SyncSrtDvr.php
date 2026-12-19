<?php

namespace App\Console\Commands;

use App\Services\SrtDvrStorageBox;
use App\Services\SrtPortMonitor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class SyncSrtDvr extends Command
{
    protected $signature = 'streamcut:sync-dvr {port : Poznati SRT UDP port}';

    protected $description = 'Prenosi izabrane DVR arhive na Storage Box bez brisanja lokalne kopije';

    public function handle(SrtDvrStorageBox $storageBox): int
    {
        $port = (int) $this->argument('port');
        if (! isset(SrtPortMonitor::FEEDS[$port])) {
            $this->error('Nepoznat SRT port.');

            return self::FAILURE;
        }

        while (true) {
            $workRemaining = false;
            foreach (glob(storage_path('app/private/srt-archives/'.$port.'/*/metadata.json')) ?: [] as $metadataPath) {
                $directory = dirname($metadataPath);
                $session = basename($directory);
                if (! Str::isUuid($session)) {
                    continue;
                }

                $metadata = $this->readJson($metadataPath);
                if (($metadata['destination'] ?? 'local') !== 'storage_box' || ($metadata['id'] ?? null) !== $session) {
                    continue;
                }

                $statusPath = $directory.'/sync-status.json';
                if (($this->readJson($statusPath)['state'] ?? null) === 'complete') {
                    continue;
                }

                $this->writeStatus($statusPath, 'syncing');
                try {
                    $storageBox->sync($port, $session, $directory);
                    $latestMetadata = $this->readJson($metadataPath);
                    $stoppedAt = $metadata['stopped_at'] ?? null;
                    $complete = $stoppedAt !== null && $stoppedAt === ($latestMetadata['stopped_at'] ?? null);
                    $this->writeStatus($statusPath, $complete ? 'complete' : 'syncing');
                    $workRemaining = $workRemaining || ! $complete;
                } catch (RuntimeException $exception) {
                    Log::warning('srt_dvr.storage_box_sync_failed', [
                        'port' => $port,
                        'session' => $session,
                        'reason' => $exception->getMessage(),
                    ]);
                    $this->writeStatus($statusPath, 'retrying');
                    $workRemaining = true;
                }
            }

            if (! $workRemaining) {
                return self::SUCCESS;
            }

            sleep(15);
        }
    }

    /** @return array<string, mixed> */
    private function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $value = json_decode(File::get($path), true);

        return is_array($value) ? $value : [];
    }

    private function writeStatus(string $path, string $state): void
    {
        File::put($path, json_encode([
            'state' => $state,
            'checked_at' => now('UTC')->toIso8601String(),
        ], JSON_THROW_ON_ERROR));
    }
}

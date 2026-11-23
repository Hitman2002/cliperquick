<?php

namespace App\Services;

use App\Exceptions\ClipArchiveException;
use App\Exceptions\FinalHighlightStorageException;
use App\Models\Clip;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class FinalHighlightStorage
{
    private const PATH_PATTERN = '~^final_highlights/events/event-\d+/clip-\d+/final-[0-9a-f]{16}\.mp4$~';

    public function enabled(): bool
    {
        return (bool) config('services.final_highlights.enabled');
    }

    public function isRemotePath(?string $path): bool
    {
        return $path !== null && preg_match(self::PATH_PATTERN, $path) === 1;
    }

    public function publish(Clip $clip, string $localPath): string
    {
        if (! $this->enabled()) {
            return $localPath;
        }

        $source = Storage::disk('local')->path($localPath);
        if (! is_file($source) || filesize($source) === 0) {
            throw new ClipArchiveException('Finalni video nije dostupan za prenos.');
        }

        $path = "final_highlights/events/event-{$clip->event_id}/clip-{$clip->id}/final-".bin2hex(random_bytes(8)).'.mp4';
        $temporary = dirname($path).'/upload-'.bin2hex(random_bytes(8)).'.part';
        $expectedHash = hash_file('sha256', $source);
        $this->run($this->ssh(['mkdir', '-p', dirname($path)]), 60, 3);

        try {
            $this->run($this->scp($source, $this->remoteAddress($temporary)), 1800, 3);
            if (! hash_equals($expectedHash, $this->remoteHash($temporary))) {
                throw new FinalHighlightStorageException('Preneti video ne odgovara izvornom fajlu.');
            }

            try {
                $this->run($this->ssh(['mv', $temporary, $path]), 60, 3);
            } catch (FinalHighlightStorageException $exception) {
                try {
                    $moved = hash_equals($expectedHash, $this->remoteHash($path));
                } catch (FinalHighlightStorageException) {
                    $moved = false;
                }
                if (! $moved) {
                    throw $exception;
                }
            }
            if (! hash_equals($expectedHash, $this->remoteHash($path))) {
                throw new FinalHighlightStorageException('Finalni video nije potvrđen na Storage Boxu.');
            }
        } catch (\Throwable $exception) {
            $this->runQuietly($this->ssh(['rm', '-f', $temporary]));
            throw $exception;
        }

        $poster = Clip::posterPathForVideo($localPath);
        if ($poster && Storage::disk('local')->exists($poster)) {
            Storage::disk('local')->copy($poster, "approved-clips/{$clip->event_id}/clip-{$clip->id}/".basename($path, '.mp4').'.jpg');
        }

        return $path;
    }

    public function size(string $path): int
    {
        $this->assertRemotePath($path);
        $mountedFile = $this->mountedFile($path);
        if ($mountedFile !== null) {
            $size = @filesize($mountedFile);
            if ($size !== false) {
                return $size;
            }
        }

        $output = trim($this->run($this->ssh(['stat', '-c', '%s', $path]), 60, 3));

        return ctype_digit($output) ? (int) $output : 0;
    }

    public function download(string $path, string $destination): void
    {
        $this->assertRemotePath($path);
        $this->run($this->scp($this->remoteAddress($path), $destination), 1800, 3);
        if (! is_file($destination) || filesize($destination) === 0) {
            throw new FinalHighlightStorageException('Finalni video nije dostupan za obradu.');
        }
    }

    public function stream(string $path, int $start, int $end): void
    {
        $this->assertRemotePath($path);
        $mountedFile = $this->mountedFile($path);
        if ($mountedFile !== null) {
            $stream = @fopen($mountedFile, 'rb');
            if ($stream !== false) {
                try {
                    if (fseek($stream, $start) !== 0) {
                        throw new FinalHighlightStorageException('Čitanje videa sa Storage Boxa je prekinuto.');
                    }
                    $remaining = $end - $start + 1;
                    while ($remaining > 0 && ! feof($stream)) {
                        $chunk = fread($stream, min(65536, $remaining));
                        if ($chunk === false || $chunk === '') {
                            break;
                        }
                        echo $chunk;
                        $remaining -= strlen($chunk);
                    }
                    if ($remaining !== 0) {
                        throw new FinalHighlightStorageException('Čitanje videa sa Storage Boxa je prekinuto.');
                    }

                    return;
                } finally {
                    fclose($stream);
                }
            }
        }

        $blockSize = 65536;
        $skip = intdiv($start, $blockSize);
        $discard = $start % $blockSize;
        $remaining = $end - $start + 1;
        $blocks = (int) ceil(($discard + $remaining) / $blockSize);
        $process = $this->streamProcess($path, $blockSize, $skip, $blocks);
        $process->setTimeout(1800);
        $process->start();

        foreach ($process->getIterator() as $type => $chunk) {
            if ($type !== Process::OUT) {
                continue;
            }
            if ($discard > 0) {
                $drop = min($discard, strlen($chunk));
                $chunk = substr($chunk, $drop);
                $discard -= $drop;
            }
            if ($chunk !== '' && $remaining > 0) {
                $data = substr($chunk, 0, $remaining);
                echo $data;
                $remaining -= strlen($data);
            }
        }

        if (! $process->isSuccessful() || $remaining !== 0) {
            throw new FinalHighlightStorageException('Čitanje videa sa Storage Boxa je prekinuto.');
        }
    }

    public function delete(string $path): void
    {
        $this->assertRemotePath($path);
        $this->run($this->ssh(['rm', '-f', $path]));
    }

    private function remoteHash(string $path): string
    {
        $output = $this->run($this->ssh(['sha256sum', $path]), 1800, 3);

        return strtolower(strtok(trim($output), ' ') ?: '');
    }

    private function assertRemotePath(string $path): void
    {
        if (! $this->isRemotePath($path)) {
            throw new ClipArchiveException('Putanja finalnog videa nije ispravna.');
        }
    }

    private function mountedFile(string $path): ?string
    {
        $mountPath = config('services.final_highlights.mount_path');
        if (! is_string($mountPath) || $mountPath === '') {
            return null;
        }

        $file = rtrim($mountPath, '/').'/'.$path;

        return is_file($file) ? $file : null;
    }

    protected function streamProcess(string $path, int $blockSize, int $skip, int $blocks): Process
    {
        return new Process($this->ssh(['dd', 'if='.$path, 'bs='.$blockSize, 'skip='.$skip, 'count='.$blocks]), base_path());
    }

    /** @param array<int, string> $command
     * @return array<int, string>
     */
    private function ssh(array $command): array
    {
        return [
            'ssh', '-p', (string) config('services.final_highlights.port'),
            '-i', (string) config('services.final_highlights.key'),
            '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes',
            '-o', 'UserKnownHostsFile='.(string) config('services.final_highlights.known_hosts'),
            '-o', 'ConnectTimeout=15',
            config('services.final_highlights.user').'@'.config('services.final_highlights.host'),
            ...$command,
        ];
    }

    /** @return array<int, string> */
    private function scp(string $source, string $destination): array
    {
        return [
            'scp', '-P', (string) config('services.final_highlights.port'),
            '-i', (string) config('services.final_highlights.key'),
            '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes',
            '-o', 'UserKnownHostsFile='.(string) config('services.final_highlights.known_hosts'),
            '-o', 'ConnectTimeout=15',
            $source,
            $destination,
        ];
    }

    private function remoteAddress(string $path): string
    {
        return config('services.final_highlights.user').'@'.config('services.final_highlights.host').':'.$path;
    }

    /** @param array<int, string> $command */
    private function run(array $command, int $timeout = 60, int $attempts = 1): string
    {
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $process = new Process($command, base_path());
            $process->setTimeout($timeout);
            $process->run();
            if ($process->isSuccessful()) {
                return $process->getOutput();
            }
            if ($attempt < $attempts) {
                usleep($attempt * 250000);
            }
        }

        Log::warning('final_highlight_storage.command_failed', [
            'program' => $command[0],
            'exit_code' => $process->getExitCode(),
            'error' => substr(trim($process->getErrorOutput()), 0, 500),
            'attempts' => $attempts,
        ]);

        throw new FinalHighlightStorageException('Storage Box trenutno nije dostupan. Pokušajte ponovo.');
    }

    /** @param array<int, string> $command */
    private function runQuietly(array $command): void
    {
        try {
            $this->run($command);
        } catch (\Throwable) {
            // A failed cleanup is safe to retry without hiding the upload error.
        }
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class SrtDvrStorageBox
{
    public function progressPercent(int $port, string $session, int $localBytes): ?float
    {
        $remote = $this->remotePath($port, $session);
        $mountPath = config('services.final_highlights.mount_path');
        if ($localBytes <= 0 || ! is_string($mountPath) || $mountPath === '') {
            return null;
        }

        $directory = rtrim($mountPath, '/').'/'.$remote;
        if (! is_dir($directory)) {
            return null;
        }

        try {
            $process = new Process(['du', '-sb', $directory], base_path());
            $process->setTimeout(5);
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        if (! $process->isSuccessful() || ! preg_match('/^(\d+)\s/', $process->getOutput(), $matches)) {
            return null;
        }

        return $this->percentFromBytes((int) $matches[1], $localBytes);
    }

    public function percentFromBytes(int $transferredBytes, int $localBytes): float
    {
        if ($localBytes <= 0) {
            return 0.0;
        }

        return min(99.9, floor(max(0, $transferredBytes) * 1000 / $localBytes) / 10);
    }

    public function prepare(int $port, string $session): void
    {
        $remote = $this->remotePath($port, $session);
        if (! config('services.final_highlights.enabled')) {
            throw new RuntimeException('Storage Box nije uključen.');
        }

        $this->run($this->ssh(['mkdir', '-p', $remote]), 30);
    }

    public function sync(int $port, string $session, string $directory): void
    {
        $this->prepare($port, $session);
        if (! is_dir($directory)) {
            throw new RuntimeException('Lokalni DVR nije dostupan za prenos.');
        }

        $command = [
            'rsync', '-r', '-t', '--no-perms', '--no-owner', '--no-group',
            '--partial-dir=.rsync-partial', '--delay-updates',
            '--exclude=sync-status.json', '--exclude=.rsync-partial/',
            '-e', implode(' ', $this->sshOptions()),
            rtrim($directory, '/').'/',
            config('services.final_highlights.user').'@'.config('services.final_highlights.host').':'.$this->remotePath($port, $session).'/',
        ];

        $this->run($command, 7200);
    }

    /** @param array<int, string> $command
     * @return array<int, string>
     */
    private function ssh(array $command): array
    {
        return [
            ...$this->sshOptions(),
            config('services.final_highlights.user').'@'.config('services.final_highlights.host'),
            ...$command,
        ];
    }

    /** @return array<int, string> */
    private function sshOptions(): array
    {
        return [
            'ssh', '-p', (string) config('services.final_highlights.port'),
            '-i', (string) config('services.final_highlights.key'),
            '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes',
            '-o', 'UserKnownHostsFile='.(string) config('services.final_highlights.known_hosts'),
            '-o', 'ConnectTimeout=15',
        ];
    }

    private function remotePath(int $port, string $session): string
    {
        if (! isset(SrtPortMonitor::FEEDS[$port]) || ! Str::isUuid($session)) {
            throw new RuntimeException('Neispravan DVR port ili sesija.');
        }

        return 'livestream-dvr/'.$port.'/'.$session;
    }

    /** @param array<int, string> $command */
    private function run(array $command, int $timeout): void
    {
        $process = new Process($command, base_path());
        $process->setTimeout($timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Prenos na Storage Box nije uspeo: '.mb_substr(trim($process->getErrorOutput()), 0, 250));
        }
    }
}

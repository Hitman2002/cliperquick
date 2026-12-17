<?php

namespace App\Services;

use App\Models\Stream;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class SrtPortMonitor
{
    public function __construct(private readonly SrtDvrManager $dvr) {}

    /** @var array<int, array{name: string, path: string}> */
    public const FEEDS = [
        10020 => ['name' => 'Auxerre - Toulouse', 'path' => 'm-aux-tou'],
        10021 => ['name' => 'Hamburger SV - Schalke', 'path' => 'm-hsv-s04'],
        10022 => ['name' => 'Udinese - Frosinone', 'path' => 'm-udi-fro'],
        10023 => ['name' => 'Elche - Sevilla', 'path' => 'm-elc-sev'],
        10024 => ['name' => 'Bournemouth - Plzen', 'path' => 'm-bou-plz'],
        10025 => ['name' => 'Panathinaikos - Olympiacos', 'path' => 'el-pan-oly'],
        10026 => ['name' => 'Virtus Bologna - Maccabi Tel Aviv', 'path' => 'el-vir-mta'],
        10027 => ['name' => 'Partizan Mozzart Bet - Barcelona', 'path' => 'el-par-bar'],
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function statuses(): array
    {
        $process = new Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/cliper-srt-port-control', 'list'], base_path());
        $process->setTimeout(5);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Režim SRT portova nije dostupan.');
        }

        $modes = [];
        foreach (explode("\n", $process->getOutput()) as $line) {
            if (preg_match('/^(1002[0-7])\s+(streamid|plain|closed|unknown)$/', trim($line), $matches)) {
                $modes[(int) $matches[1]] = $matches[2];
            }
        }

        $paths = null;
        try {
            $response = Http::connectTimeout(1)->timeout(3)->get('http://127.0.0.1:9997/v3/paths/list');
            if ($response->successful()) {
                $paths = collect($response->json('items', []))->keyBy('name');
            }
        } catch (ConnectionException) {
            $paths = null;
        }

        $streams = Stream::query()->where('protocol', 'srt')->get()
            ->keyBy(fn (Stream $stream) => $stream->srtPath());
        $statuses = [];
        foreach (self::FEEDS as $port => $feed) {
            $path = $paths?->get($feed['path']);
            $videoTrack = collect(is_array($path['tracks2'] ?? null) ? $path['tracks2'] : [])
                ->first(fn ($track) => is_array($track) && in_array($track['codec'] ?? null, ['H264', 'H265', 'AV1', 'VP9'], true));
            $width = data_get($videoTrack, 'codecProps.width');
            $height = data_get($videoTrack, 'codecProps.height');
            $playlist = public_path('live-preview/'.$feed['path'].'/index.m3u8');
            $lastModified = is_file($playlist) ? filemtime($playlist) : false;
            $statuses[] = [
                'port' => $port,
                'name' => $streams->get($feed['path'])?->name ?? $feed['name'],
                'mode' => $modes[$port] ?? 'unknown',
                'receiving' => $paths === null ? null : (bool) ($path['ready'] ?? false),
                'tracks' => is_array($path['tracks'] ?? null) ? $path['tracks'] : [],
                'last_preview_at' => $lastModified === false
                    ? null
                    : CarbonImmutable::createFromTimestamp($lastModified, 'UTC')->setTimezone('Europe/Belgrade')->format('d.m. H:i:s'),
                'last_preview_epoch' => $lastModified === false ? null : $lastModified,
                'video_resolution' => is_numeric($width) && is_numeric($height) ? (int) $width.' × '.(int) $height : null,
                'inbound_bytes' => is_numeric($path['inboundBytes'] ?? null) ? (int) $path['inboundBytes'] : null,
                'inbound_frame_errors' => is_numeric($path['inboundFramesInError'] ?? null) ? (int) $path['inboundFramesInError'] : null,
                'source_ready_at' => is_string($path['readyTime'] ?? null) ? $path['readyTime'] : null,
                'dvr' => $this->dvr->overview($port),
            ];
        }

        return $statuses;
    }

    public function switchMode(int $port, string $mode): void
    {
        if (! isset(self::FEEDS[$port]) || ! in_array($mode, ['plain', 'streamid', 'closed'], true)) {
            throw new RuntimeException('Nepoznat SRT port ili režim.');
        }

        $process = new Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/cliper-srt-port-control', (string) $port, $mode], base_path());
        $process->setTimeout(30);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Prebacivanje SRT porta nije uspelo.');
        }
    }
}

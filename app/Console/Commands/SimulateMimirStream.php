<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\MimirStream;
use App\Services\MimirSegmentPlaylist;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SimulateMimirStream extends Command
{
    protected $signature = 'mimir:simulate
        {source : Direktorijum TS segmenata u public/live-preview}
        {--event= : ID test eventa na koji se povezuje simulator}
        {--id= : Jedinstveni Mimir ID; podrazumevano se generiše novi}
        {--count=20 : Broj segmenata za slanje}
        {--start=0 : Pozicija prvog fajla u sortiranom spisku}
        {--interval=2 : Razmak između poruka u sekundama}
        {--dry-run : Prikaži plan bez slanja i izmena}';

    protected $description = 'Šalje sačuvane TS segmente na Mimir API kao simulirani live prenos';

    public function handle(MimirSegmentPlaylist $playlist): int
    {
        $source = (string) $this->argument('source');
        $count = filter_var($this->option('count'), FILTER_VALIDATE_INT);
        $start = filter_var($this->option('start'), FILTER_VALIDATE_INT);
        $interval = filter_var($this->option('interval'), FILTER_VALIDATE_FLOAT);
        if (! preg_match('/^[a-z0-9-]+$/', $source)
            || $count === false || $count < 1 || $count > 120
            || $start === false || $start < 0
            || $interval === false || $interval < 0 || $interval > 60) {
            $this->error('Izvor, broj segmenata, početna pozicija ili interval nisu ispravni.');

            return self::FAILURE;
        }

        $baseUrl = rtrim((string) config('app.url'), '/');
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        if (! str_starts_with($baseUrl, 'https://')
            || ! in_array($host, config('services.mimir.segment_hosts', []), true)) {
            $this->error('HTTPS domen aplikacije mora biti u MIMIR_SEGMENT_HOSTS.');

            return self::FAILURE;
        }

        $files = glob(public_path("live-preview/{$source}/segment_*.ts")) ?: [];
        sort($files, SORT_STRING);
        $selected = array_slice($files, $start, $count);
        if (count($selected) !== $count) {
            $this->error('Nema dovoljno TS segmenata u izabranom izvoru.');

            return self::FAILURE;
        }

        $previousNumber = null;
        foreach ($selected as $file) {
            preg_match('/^segment_(\d+)\.ts$/', basename($file), $matches);
            $number = isset($matches[1]) ? (int) $matches[1] : null;
            if ($number === null || ($previousNumber !== null && $number !== $previousNumber + 1)
                || ! is_file($file) || filesize($file) === 0) {
                $this->error('Izabrani TS segmenti moraju biti uzastopni i neprazni.');

                return self::FAILURE;
            }
            $previousNumber = $number;
        }

        $recordingId = (string) ($this->option('id') ?: 'sim-'.now('UTC')->format('YmdHis').'-'.Str::lower(Str::random(6)));
        if (MimirStream::query()->where('mimir_id', $recordingId)->exists()) {
            $this->error('Mimir ID već postoji. Izaberite novi ID.');

            return self::FAILURE;
        }

        $event = null;
        if ($this->option('event') !== null) {
            $eventId = filter_var($this->option('event'), FILTER_VALIDATE_INT);
            $event = $eventId ? Event::query()->find($eventId) : null;
            if (! $event) {
                $this->error('Test event nije pronađen.');

                return self::FAILURE;
            }
        }

        $previewUrl = $playlist->urlFor($recordingId);
        $this->line(json_encode([
            'id' => $recordingId,
            'source' => $source,
            'first' => basename($selected[0]),
            'last' => basename(end($selected)),
            'segments' => $count,
            'interval_seconds' => $interval,
            'event' => $event?->id,
            'preview_url' => $previewUrl,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $apiKey = (string) config('services.mimir.api_key');
        if (strlen($apiKey) < 32) {
            $this->error('MIMIR_API_KEY nije podešen.');

            return self::FAILURE;
        }

        if ($event) {
            $event->update([
                'stream_url' => $previewUrl,
                'stream_id' => null,
                'streamcut_stream_id' => null,
                'streamcut_source_path' => null,
            ]);
        }

        $apiUrl = route('api.mimir_stream');
        $eventStart = now('UTC')->format('Y-m-d\TH:i:s.v\Z');
        foreach ($selected as $index => $file) {
            $segmentUrl = $baseUrl.'/live-preview/'.$source.'/'.rawurlencode(basename($file));
            $payload = [
                'ID' => $recordingId,
                'URL' => null,
                'status' => 'in_progress',
                'Segments' => [['id' => $index, 'url' => $segmentUrl]],
            ];
            if ($index === 0) {
                $payload['event_start'] = $eventStart;
            }

            if (! $this->send($apiUrl, $payload, $index + 1, $count)) {
                return self::FAILURE;
            }
            if ($index < $count - 1 && $interval > 0) {
                usleep((int) round($interval * 1_000_000));
            }
        }

        if (! $this->send($apiUrl, [
            'ID' => $recordingId,
            'URL' => null,
            'status' => 'completed',
            'Segments' => [],
        ], $count, $count, true)) {
            return self::FAILURE;
        }

        $this->info('Simulacija je završena.');

        return self::SUCCESS;
    }

    private function send(string $url, array $payload, int $sent, int $total, bool $finished = false): bool
    {
        $label = $finished ? 'Završetak' : "Segment {$sent}/{$total}";
        try {
            $response = Http::acceptJson()->withToken((string) config('services.mimir.api_key'))
                ->connectTimeout(5)->timeout(30)->post($url, $payload);
        } catch (\Throwable $exception) {
            $this->error("{$label}: {$exception->getMessage()}");

            return false;
        }

        if ($response->status() !== 202) {
            $this->error("{$label}: HTTP {$response->status()} {$response->body()}");

            return false;
        }

        $this->line("{$label}: HTTP 202");

        return true;
    }
}

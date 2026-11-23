<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SimulateMimirMp4 extends Command
{
    protected $signature = 'mimir:simulate-mp4
        {url : HTTPS adresa dostupnog MP4 snimka}
        {--id= : Mimir ID; podrazumevano se generiše novi}
        {--dry-run : Prikaži plan bez slanja}';

    protected $description = 'Šalje Mimir API-ju probni callback sa MP4 URL-om';

    public function handle(): int
    {
        $url = (string) $this->argument('url');
        $parts = parse_url($url);
        if (! is_array($parts) || ! filter_var($url, FILTER_VALIDATE_URL)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! str_ends_with(strtolower((string) ($parts['path'] ?? '')), '.mp4')) {
            $this->error('MP4 izvor mora biti dostupna HTTPS adresa koja se završava na .mp4.');

            return self::FAILURE;
        }

        $recordingId = (string) ($this->option('id') ?: 'sim-mp4-'.now('UTC')->format('YmdHis').'-'.Str::lower(Str::random(6)));
        $payload = ['ID' => $recordingId, 'URL' => $url, 'Segments' => []];
        $this->line(json_encode([
            'id' => $recordingId,
            'mp4_host' => $parts['host'],
            'mp4_path' => $parts['path'],
            'api' => route('api.mimir_stream'),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $apiKey = (string) config('services.mimir.api_key');
        if (strlen($apiKey) < 32) {
            $this->error('MIMIR_API_KEY nije podešen.');

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()->withToken($apiKey)->connectTimeout(5)->timeout(15)
                ->post(route('api.mimir_stream'), $payload);
        } catch (\Throwable $exception) {
            $this->error('MP4 callback nije poslat: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($response->status() !== 202) {
            $this->error("MP4 callback je odbijen: HTTP {$response->status()} {$response->body()}");

            return self::FAILURE;
        }

        $this->info("Mimir ID {$recordingId}: MP4 callback prihvaćen (HTTP 202).");

        return self::SUCCESS;
    }
}

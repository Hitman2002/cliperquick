<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SportsDataClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly ?string $account,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function club(int $id): ?array
    {
        return $this->cached("sportsdata.club.{$id}", "/clubs/{$id}");
    }

    /**
     * @return array<int, string>|null Null means the roster could not be loaded.
     */
    public function clubPlayers(int $id): ?array
    {
        $records = $this->clubPlayerRecords($id);

        if ($records === null) {
            return null;
        }

        $names = array_values(array_unique(array_column($records, 'name')));
        natcasesort($names);

        return array_values($names);
    }

    /**
     * @return array<int, array{id: int|null, name: string}>|null
     */
    public function clubPlayerRecords(int $id): ?array
    {
        $cacheKey = "sportsdata.club-player-records.{$id}";

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $records = [];

        for ($offset = 0; $offset < 500; $offset += 100) {
            $response = $this->get("/clubs/{$id}/players", ['limit' => 100, 'offset' => $offset]);
            $page = $response['data'] ?? null;

            if (! is_array($page)) {
                return null;
            }

            foreach ($page as $entry) {
                $player = is_array($entry) ? ($entry['player'] ?? $entry) : null;
                $name = is_array($player) ? ($player['display_name'] ?? null) : null;

                if (is_string($name) && filled($name)) {
                    $records[] = [
                        'id' => isset($player['id']) && is_numeric($player['id']) ? (int) $player['id'] : null,
                        'name' => trim($name),
                    ];
                }
            }

            if (count($page) < 100) {
                break;
            }
        }

        Cache::put($cacheKey, $records, now()->addDay());

        return $records;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function player(int $id): ?array
    {
        return $this->cached("sportsdata.player.{$id}", "/players/{$id}");
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public function competitionSeasons(int $id): ?array
    {
        $data = $this->cached("sportsdata.competition-seasons.{$id}", "/competitions/{$id}/seasons");

        return is_array($data) && array_is_list($data) ? $data : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function competition(int $id): ?array
    {
        return $this->cached("sportsdata.competition.{$id}", "/competitions/{$id}");
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query): array
    {
        return $this->searchRaw($query) ?? [];
    }

    /**
     * Resolve a club by name via search, caching the name-to-ID match for a week.
     *
     * @return array<string, mixed>|null
     */
    public function clubByName(string $name): ?array
    {
        $id = $this->resolveIdByName('club', $name);

        return $id ? $this->club($id) : null;
    }

    /**
     * Resolve a competition by name via search, caching the name-to-ID match for a week.
     *
     * @return array<string, mixed>|null
     */
    public function competitionByName(string $name): ?array
    {
        $id = $this->resolveIdByName('competition', $name);

        return $id ? $this->competition($id) : null;
    }

    private function resolveIdByName(string $type, string $name): ?int
    {
        $cacheKey = "sportsdata.{$type}-by-name.".Str::slug($name);

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $rawResults = $this->searchRaw($name);

        // The search request itself failed (API down, bad key, etc.) — don't cache a
        // "no match" result, or a transient outage would hide results for a week.
        if ($rawResults === null) {
            return null;
        }

        $results = collect($rawResults)->where('type', $type);

        $match = $results->first(fn (array $result) => strcasecmp($result['display_name'] ?? '', $name) === 0)
            ?? $results->first();

        $id = $match['id'] ?? null;

        Cache::put($cacheKey, $id, now()->addWeek());

        return $id;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function searchRaw(string $query): ?array
    {
        $response = $this->get('/search', ['q' => $query]);

        return $response['data'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cached(string $cacheKey, string $path): ?array
    {
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $response = $this->get($path);
        $data = $response['data'] ?? null;

        if ($data !== null) {
            Cache::put($cacheKey, $data, now()->addDay());
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    private function get(string $path, array $query = []): ?array
    {
        if (blank($this->apiKey) || blank($this->account)) {
            return null;
        }

        try {
            $response = Http::baseUrl($this->baseUrl)
                ->withHeaders([
                    'X-API-Key' => $this->apiKey,
                    'X-Client-Account' => $this->account,
                    'X-API-Version' => '1',
                ])
                ->timeout(5)
                ->get($path, $query);
        } catch (ConnectionException $exception) {
            Log::warning('SportsData API connection failed', ['path' => $path, 'message' => $exception->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('SportsData API request failed', ['path' => $path, 'status' => $response->status()]);

            return null;
        }

        return $response->json();
    }
}

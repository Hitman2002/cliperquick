<?php

namespace App\Services;

use App\Sport;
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
     * @return array<string, mixed>|null
     */
    public function cachedClub(int $id): ?array
    {
        return Cache::get("sportsdata.club.{$id}");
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

    public function playerDisplayName(Sport $sport, ?int $clubId, string $clubName, string $playerName): ?string
    {
        $club = $clubId ? $this->club($clubId) : $this->clubForSportByName($sport, $clubName);
        $abbreviation = $club['abbreviation'] ?? null;
        if (! is_string($abbreviation) || ! preg_match('/^[A-Za-z0-9]{2,10}$/', $abbreviation)) {
            return null;
        }

        $query = $playerName;
        if (str_contains($query, ',')) {
            [$lastName, $firstName] = array_map('trim', explode(',', $query, 2));
            $query = trim($firstName.' '.$lastName);
        }

        $sportCode = $sport === Sport::Basketball ? 'BC' : 'SC';
        $cacheKey = 'sportsdata.player-display-name.'.$sportCode.'.'.$club['id'].'.'.sha1(Str::lower(Str::ascii($query)));
        $cachedName = Cache::get($cacheKey);
        if (is_string($cachedName)) {
            return $cachedName;
        }

        $response = $this->get("/sports/{$sportCode}/clubs/{$abbreviation}/players", ['q' => $query]);
        $players = $response['data'] ?? null;
        if (! is_array($players)) {
            return null;
        }

        $incomingWords = $this->nameWords($playerName);
        $matches = array_values(array_filter($players, function (mixed $player) use ($incomingWords): bool {
            if (! is_array($player)) {
                return false;
            }

            $fullName = trim(($player['first_name'] ?? '').' '.($player['last_name'] ?? ''));
            $playerWords = $this->nameWords($fullName);

            return $incomingWords !== [] && count(array_diff($incomingWords, $playerWords)) === 0;
        }));
        if (count($matches) !== 1) {
            return null;
        }

        $displayName = $matches[0]['display_name'] ?? null;

        if (! is_string($displayName) || blank(trim($displayName))) {
            return null;
        }

        $displayName = trim($displayName);
        Cache::put($cacheKey, $displayName, now()->addDay());

        return $displayName;
    }

    /** @return array<string, mixed>|null */
    public function clubForSportByName(Sport $sport, string $clubName): ?array
    {
        $cacheKey = 'sportsdata.club-for-sport.'.$sport->value.'.'.Str::slug($clubName);
        $cachedId = Cache::get($cacheKey);
        if (is_numeric($cachedId)) {
            return $this->club((int) $cachedId);
        }

        $results = $this->searchRaw($clubName);
        if ($results === null) {
            return null;
        }

        $sportId = $sport === Sport::Basketball ? 2 : 1;
        $requestedName = array_values(array_diff($this->nameWords($clubName), ['kk', 'fk', 'fc', 'afc']));
        $matches = [];
        foreach ($results as $result) {
            if (! is_array($result) || ($result['type'] ?? null) !== 'club' || ! is_numeric($result['id'] ?? null)) {
                continue;
            }

            $club = $this->club((int) $result['id']);
            if (($club['sport_id'] ?? null) != $sportId) {
                continue;
            }

            foreach (['short_name', 'name'] as $field) {
                $candidateName = is_string($club[$field] ?? null)
                    ? array_values(array_diff($this->nameWords($club[$field]), ['kk', 'fk', 'fc', 'afc']))
                    : [];
                if ($requestedName !== [] && $candidateName === $requestedName) {
                    $matches[(int) $club['id']] = $club;
                    break;
                }
            }
        }

        if (count($matches) !== 1) {
            return null;
        }

        $club = reset($matches);
        Cache::put($cacheKey, $club['id'], now()->addDay());

        return $club;
    }

    /** @return array<int, string> */
    private function nameWords(string $name): array
    {
        $normalized = Str::lower(Str::ascii($name));
        $words = preg_split('/[^a-z0-9]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_diff($words ?: [], ['jr', 'sr']));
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
     * @return array<string, mixed>|null
     */
    public function cachedCompetition(int $id): ?array
    {
        return Cache::get("sportsdata.competition.{$id}");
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
     * @return array<string, mixed>|null
     */
    public function cachedClubByName(string $name): ?array
    {
        $id = Cache::get('sportsdata.club-by-name.'.Str::slug($name));

        return $id ? $this->cachedClub($id) : null;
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

    /**
     * @return array<string, mixed>|null
     */
    public function cachedCompetitionByName(string $name): ?array
    {
        $id = Cache::get('sportsdata.competition-by-name.'.Str::slug($name));

        return $id ? $this->cachedCompetition($id) : null;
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

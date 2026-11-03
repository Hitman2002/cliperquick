<?php

namespace App\Services;

use App\Models\Clip;

class ClipTagBuilder
{
    public function __construct(private readonly SportsDataClient $sportsData) {}

    /**
     * Build a snapshot of the information known when the clip is reviewed.
     * Missing API fields are omitted instead of guessed.
     *
     * @return array<int, array{key: string, label: string, value: string}>
     */
    public function build(Clip $clip, string $team, ?string $playerName): array
    {
        $event = $clip->event;
        $tags = [];

        $this->add($tags, 'player', 'Igrač', $playerName);
        $this->add($tags, 'team', 'Tim', $team);

        $club = $team === $event->home_team ? $event->homeClub() : $event->awayClub();
        $clubId = $team === $event->home_team ? $event->home_club_api_id : $event->away_club_api_id;
        $clubId ??= $club['id'] ?? null;
        $this->add($tags, 'club', 'Klub', $club['display_name'] ?? $club['name'] ?? null);

        $competition = $event->competitionData();
        $this->add($tags, 'competition', 'Takmičenje', $event->competition);
        $competitionId = $event->competition_api_id ?? $competition['id'] ?? null;

        if (is_numeric($competitionId)) {
            $season = $this->seasonAt((int) $competitionId, $event->kickoff_at?->toDateString());
            $this->add($tags, 'season', 'Sezona', $season['display_name'] ?? $season['name'] ?? $season['label'] ?? null);
        }

        if (filled($playerName) && is_numeric($clubId)) {
            $records = $this->sportsData->clubPlayerRecords((int) $clubId);
            $record = collect($records ?? [])->first(fn (array $entry) => $entry['name'] === $playerName);
            $profile = is_numeric($record['id'] ?? null) ? $this->sportsData->player((int) $record['id']) : null;

            if (is_array($profile)) {
                $this->add($tags, 'first_name', 'Ime', $profile['first_name'] ?? null);
                $this->add($tags, 'last_name', 'Prezime', $profile['last_name'] ?? null);
                $this->add($tags, 'nationality', 'Državljanstvo', $profile['nationality']['name'] ?? null);
                $this->add($tags, 'birth_date', 'Datum rođenja', $profile['date_of_birth'] ?? null);
                $this->add($tags, 'birth_city', 'Mesto rođenja', $profile['birth_city'] ?? null);
                $this->add($tags, 'birth_country', 'Država rođenja', $profile['birth_country']['name'] ?? null);
                $this->add($tags, 'height', 'Visina', isset($profile['height_cm']) ? $profile['height_cm'].' cm' : null);
                $this->add($tags, 'weight', 'Težina', isset($profile['weight_kg']) ? $profile['weight_kg'].' kg' : null);
                $foot = match ($profile['preferred_foot'] ?? null) {
                    'left' => 'Leva',
                    'right' => 'Desna',
                    'both' => 'Obe',
                    default => null,
                };
                $this->add($tags, 'preferred_foot', 'Dominantna noga', $foot);
            }
        }

        return $tags;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function seasonAt(int $competitionId, ?string $date): ?array
    {
        if ($date === null) {
            return null;
        }

        foreach ($this->sportsData->competitionSeasons($competitionId) ?? [] as $season) {
            if (! is_array($season)) {
                continue;
            }

            $start = $season['start_date'] ?? $season['starts_at'] ?? $season['start_at'] ?? $season['start'] ?? null;
            $end = $season['end_date'] ?? $season['ends_at'] ?? $season['end_at'] ?? $season['end'] ?? null;

            if (is_string($start) && is_string($end)
                && preg_match('/^\d{4}-\d{2}-\d{2}/', $start)
                && preg_match('/^\d{4}-\d{2}-\d{2}/', $end)
                && substr($start, 0, 10) <= $date && $date <= substr($end, 0, 10)) {
                return $season;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{key: string, label: string, value: string}>  $tags
     */
    private function add(array &$tags, string $key, string $label, mixed $value): void
    {
        if (! is_scalar($value) || blank((string) $value)) {
            return;
        }

        $tags[] = ['key' => $key, 'label' => $label, 'value' => (string) $value];
    }
}

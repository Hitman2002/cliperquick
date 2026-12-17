<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\SportsDataClient;
use App\Sport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:backfill-logo-urls {--fetch-missing : Fetch records missing from the local cache}')]
#[Description('Save club and competition logo URLs on existing football events')]
class BackfillEventLogoUrls extends Command
{
    public function handle(SportsDataClient $sportsData): int
    {
        $updatedEvents = 0;
        $fetchMissing = (bool) $this->option('fetch-missing');

        Event::query()->where('sport', Sport::Football->value)->chunkById(100, function ($events) use ($sportsData, $fetchMissing, &$updatedEvents): void {
            foreach ($events as $event) {
                $updates = [];

                foreach ([
                    ['competition_api_id', 'competition', 'competition_logo_url', false],
                    ['home_club_api_id', 'home_team', 'home_club_logo_url', true],
                    ['away_club_api_id', 'away_team', 'away_club_logo_url', true],
                ] as [$idField, $nameField, $logoField, $isClub]) {
                    if ($event->{$logoField}) {
                        continue;
                    }

                    $id = $event->{$idField};
                    $savedLogoUrl = $id
                        ? Event::query()->where($idField, $id)->whereNotNull($logoField)->value($logoField)
                        : null;
                    $savedLogoUrl ??= Event::query()->where($nameField, $event->{$nameField})->whereNotNull($logoField)->value($logoField);
                    if ($savedLogoUrl) {
                        $updates[$logoField] = $savedLogoUrl;

                        continue;
                    }

                    $record = $id
                        ? ($isClub ? $sportsData->cachedClub((int) $id) : $sportsData->cachedCompetition((int) $id))
                        : ($isClub ? $sportsData->cachedClubByName($event->{$nameField}) : $sportsData->cachedCompetitionByName($event->{$nameField}));

                    if ($record === null && $fetchMissing) {
                        $record = $id
                            ? ($isClub ? $sportsData->club((int) $id) : $sportsData->competition((int) $id))
                            : ($isClub ? $sportsData->clubByName($event->{$nameField}) : $sportsData->competitionByName($event->{$nameField}));
                    }

                    if ($logoUrl = Event::logoUrlFromSportsData($record)) {
                        $updates[$logoField] = $logoUrl;
                    }
                }

                if ($updates !== []) {
                    $event->update($updates);
                    $updatedEvents++;
                }
            }
        });

        $this->info("Updated {$updatedEvents} events.");

        foreach (['competition_logo_url', 'home_club_logo_url', 'away_club_logo_url'] as $logoField) {
            $missingCount = Event::query()->where('sport', Sport::Football->value)->whereNull($logoField)->count();
            $this->line("{$logoField}: {$missingCount} football events missing URL.");
        }

        return self::SUCCESS;
    }
}

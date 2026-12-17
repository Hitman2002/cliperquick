<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\SportsDataClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:backfill-club-abbreviations {--dry-run : Check matches without saving} {--event= : Limit to one event ID}')]
#[Description('Save SportsData club abbreviations on existing events')]
class BackfillEventClubAbbreviations extends Command
{
    public function handle(SportsDataClient $sportsData): int
    {
        $updated = 0;
        $unresolved = 0;
        $query = Event::query()->where(function ($events): void {
            $events->whereNull('home_club_abbreviation')->orWhereNull('away_club_abbreviation');
        });
        if ($this->option('event')) {
            $query->whereKey((int) $this->option('event'));
        }

        $query->chunkById(100, function ($events) use ($sportsData, &$updated, &$unresolved): void {
            foreach ($events as $event) {
                $changes = [];
                foreach (['home', 'away'] as $side) {
                    $field = "{$side}_club_abbreviation";
                    if ($event->{$field}) {
                        continue;
                    }

                    $clubId = $event->{"{$side}_club_api_id"};
                    $club = $clubId
                        ? $sportsData->club((int) $clubId)
                        : $sportsData->clubForSportByName($event->sport, $event->{"{$side}_team"});
                    $abbreviation = $club['abbreviation'] ?? null;
                    if (is_string($abbreviation) && preg_match('/^[A-Za-z0-9]{2,10}$/', $abbreviation)) {
                        $changes[$field] = strtoupper($abbreviation);
                    } else {
                        $unresolved++;
                    }
                }

                if ($changes !== []) {
                    if (! $this->option('dry-run')) {
                        $event->update($changes);
                    }
                    $updated++;
                }
            }
        });

        $action = $this->option('dry-run') ? 'Would update' : 'Updated';
        $this->info("{$action} {$updated} events; {$unresolved} club abbreviations unresolved.");

        return self::SUCCESS;
    }
}

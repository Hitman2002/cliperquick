<?php

namespace App\Jobs;

use App\ClipStatus;
use App\Models\Clip;
use App\Services\SportsDataClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ResolveStreamcutPlayerDisplayName implements ShouldQueue
{
    use Queueable;

    public int $timeout = 45;

    public function __construct(public readonly int $clipId, public readonly string $incomingName) {}

    public function handle(SportsDataClient $sportsData): void
    {
        $clip = Clip::with('event')->find($this->clipId);
        if (! $clip || $clip->status !== ClipStatus::Pending || $clip->player_name !== $this->incomingName || blank($clip->team_name)) {
            return;
        }

        $side = $clip->teamSide($clip->team_name);
        $clubId = match ($side) {
            'home' => $clip->event->home_club_api_id,
            'away' => $clip->event->away_club_api_id,
            default => null,
        };
        $clubName = match ($side) {
            'home' => $clip->event->home_team,
            'away' => $clip->event->away_team,
            default => $clip->team_name,
        };
        $displayName = $sportsData->playerDisplayName($clip->event->sport, $clubId, $clubName, $this->incomingName);
        if ($displayName === null || $displayName === $this->incomingName) {
            return;
        }

        DB::transaction(function () use ($displayName): void {
            $currentClip = Clip::query()->lockForUpdate()->find($this->clipId);
            if ($currentClip?->status === ClipStatus::Pending && $currentClip->player_name === $this->incomingName) {
                $currentClip->update(['player_name' => $displayName]);
            }
        });
    }
}

<?php

namespace App\Services;

use App\ClipStatus;
use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use Illuminate\Support\Collection;

class EventLiveScore
{
    /**
     * @return array{home: int, away: int}
     */
    public function forEvent(Event $event): array
    {
        $clips = $event->clips()
            ->whereIn('status', [ClipStatus::Pending, ClipStatus::Approved])
            ->mainReplayOrManual()
            ->with('streamcutHighlight')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        return $this->fromClips($event, $clips);
    }

    /**
     * @param  Collection<int, Clip>  $clips
     * @return array{home: int, away: int}
     */
    public function fromClips(Event $event, Collection $clips): array
    {
        $score = ['home' => 0, 'away' => 0];

        foreach ($clips as $clip) {
            if ($clip->is_replay) {
                continue;
            }

            if ($clip->home_score_at_clip !== null && $clip->away_score_at_clip !== null) {
                $score = [
                    'home' => (int) $clip->home_score_at_clip,
                    'away' => (int) $clip->away_score_at_clip,
                ];

                continue;
            }

            if ($clip->type !== ClipType::Goal) {
                continue;
            }

            $side = data_get($clip->streamcutHighlight?->payload, 'moments.0.team.side');
            if (! in_array($side, ['home', 'away'], true)) {
                $side = match ($clip->team_name) {
                    $event->home_team => 'home',
                    $event->away_team => 'away',
                    default => null,
                };
            }

            if ($side !== null) {
                $score[$side]++;
            }
        }

        return $score;
    }
}

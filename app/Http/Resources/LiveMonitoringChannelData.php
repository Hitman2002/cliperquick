<?php

namespace App\Http\Resources;

use App\Models\Event;

final class LiveMonitoringChannelData
{
    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{channel_id: string, channel_name: string, signal: string, recording: string, proxy_live: bool, proxy_dvr: bool, playback: string, synthetic: bool, event: array{id: int, home_team: string, away_team: string, competition: string, sport: string}|null}
     */
    public static function fromSnapshot(array $snapshot, ?Event $event): array
    {
        return [
            'channel_id' => (string) $snapshot['id'],
            'channel_name' => (string) $snapshot['name'],
            'signal' => (string) ($snapshot['signal_state'] ?? 'unknown'),
            'recording' => (string) ($snapshot['recording_state'] ?? 'unavailable'),
            'proxy_live' => $snapshot['proxy_live_available'] === true,
            'proxy_dvr' => $snapshot['proxy_dvr_available'] === true,
            'playback' => 'not_configured',
            'synthetic' => true,
            'event' => $event === null ? null : [
                'id' => $event->id,
                'home_team' => $event->home_team,
                'away_team' => $event->away_team,
                'competition' => $event->competition,
                'sport' => $event->sport->label(),
            ],
        ];
    }
}

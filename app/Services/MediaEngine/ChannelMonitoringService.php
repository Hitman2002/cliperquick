<?php

namespace App\Services\MediaEngine;

use App\Models\MediaEngineAssignment;
use App\Models\User;

final class ChannelMonitoringService
{
    public function __construct(
        private readonly ChannelMonitoringSource $source,
        private readonly MediaChannelAccess $access,
    ) {}

    /** @return list<array<string, mixed>> */
    public function visibleChannels(User $user): array
    {
        if (! $user->canAccessNow() || $user->trashed()) {
            return [];
        }

        $assignments = MediaEngineAssignment::query()
            ->whereNull('released_at')
            ->with('recordingSessions')
            ->get()
            ->keyBy('channel_id');

        $visible = [];
        foreach ($this->source->monitoringChannels() as $channel) {
            if (! isset($channel['id'])) {
                continue;
            }

            $assignment = $assignments->get($channel['id']);
            if ($user->role !== 'admin' && ($assignment === null || ! $this->access->canMonitor($user, $assignment->event_id))) {
                continue;
            }

            $sessionId = $channel['recording_session_id'] ?? null;
            $session = $assignment?->recordingSessions->first(
                fn ($recording): bool => $recording->external_session_id === $sessionId
            );
            $hasSessionClaim = $sessionId !== null
                || ($assignment?->recordingSessions->isNotEmpty() ?? false)
                || ($channel['proxy_live_available'] ?? false)
                || ($channel['proxy_dvr_available'] ?? false)
                || ($channel['recording_event_id'] ?? null) !== null
                || ($channel['original_timeline_id'] ?? null) !== null
                || ($channel['proxy_generation_id'] ?? null) !== null;
            $verified = $assignment !== null
                && $assignment->channel_id === $channel['id']
                && $assignment->active_channel_key === $channel['id']
                && $assignment->active_event_id === $assignment->event_id
                && $sessionId !== null
                && ($channel['recording_event_id'] ?? null) === (string) $assignment->event_id
                && in_array($channel['recording_state'] ?? null, ['accepted', 'recording'], true)
                && $session !== null
                && in_array($session->status, ['accepted', 'recording'], true)
                && $session->stopped_at === null;

            if ($hasSessionClaim && ! $verified) {
                $channel = $this->withoutUnverifiedMedia($channel);
            }

            $visible[] = array_merge($channel, [
                'reservation_state' => $assignment?->status ?? 'unreserved',
                'assignment_id' => $assignment?->id,
                'event_id' => $assignment?->event_id,
            ]);
        }

        return $visible;
    }

    /** @param array<string, mixed> $channel
     * @return array<string, mixed>
     */
    private function withoutUnverifiedMedia(array $channel): array
    {
        foreach (['recording_session_id', 'recording_event_id', 'original_timeline_id', 'proxy_generation_id', 'bitrate_kbps', 'fps', 'resolution', 'audio_channels', 'audio_levels', 'rtt_ms', 'packet_loss_percent', 'updated_at'] as $field) {
            $channel[$field] = null;
        }

        $channel['recording_state'] = 'unavailable';
        $channel['proxy_live_available'] = false;
        $channel['proxy_dvr_available'] = false;
        $channel['warnings'] = ['recording_identity_unverified'];

        return $channel;
    }
}

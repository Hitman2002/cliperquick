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
            $assignment = $assignments->get($channel['id']);
            if ($user->role !== 'admin' && ($assignment === null || ! $this->access->canMonitor($user, $assignment->event_id))) {
                continue;
            }

            $session = $assignment?->recordingSessions->sortByDesc('id')->first();
            $visible[] = array_merge($channel, [
                'reservation_state' => $assignment?->status ?? 'unreserved',
                'assignment_id' => $assignment?->id,
                'event_id' => $assignment?->event_id,
                'recording_session_id' => $channel['recording_session_id'] ?? $session?->external_session_id,
            ]);
        }

        return $visible;
    }
}

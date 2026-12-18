<?php

namespace App\Services\MediaEngine;

use App\Models\MediaEngineAssignment;
use App\Models\MediaEngineRecordingSession;
use Illuminate\Support\Facades\DB;

final class ChannelReservationService
{
    public function reserve(int $eventId, string $channelId): MediaEngineAssignment
    {
        if ($channelId === '') {
            throw new \InvalidArgumentException('Channel ID is required.');
        }

        return DB::transaction(fn (): MediaEngineAssignment => MediaEngineAssignment::create([
            'event_id' => $eventId,
            'channel_id' => $channelId,
            'active_channel_key' => $channelId,
            'active_event_id' => $eventId,
            'status' => 'reserved',
        ]));
    }

    public function attachRecording(MediaEngineAssignment $assignment, string $sessionId, string $operationId): MediaEngineRecordingSession
    {
        if ($sessionId === '' || $operationId === '') {
            throw new \InvalidArgumentException('Session and operation IDs are required.');
        }

        return DB::transaction(function () use ($assignment, $sessionId, $operationId): MediaEngineRecordingSession {
            $locked = MediaEngineAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if ($locked->released_at !== null
                || $locked->active_channel_key !== $locked->channel_id
                || $locked->active_event_id !== $locked->event_id) {
                throw new \RuntimeException('Cannot attach recording to a released channel.');
            }

            if ($locked->recordingSessions()->whereIn('status', ['accepted', 'recording'])->whereNull('stopped_at')->exists()) {
                throw new \RuntimeException('Channel assignment already has an active recording.');
            }

            return $locked->recordingSessions()->create([
                'external_session_id' => $sessionId,
                'status' => 'accepted',
                'start_operation_id' => $operationId,
            ]);
        });
    }

    public function release(MediaEngineAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment): void {
            $locked = MediaEngineAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if ($locked->released_at !== null) {
                return;
            }

            $locked->update([
                'active_channel_key' => null,
                'active_event_id' => null,
                'status' => 'released',
                'released_at' => now(),
            ]);
        });
    }
}

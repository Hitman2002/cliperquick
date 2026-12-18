<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('events.{eventId}.clips', function (User $user, int $eventId): bool {
    if (! $user->canAccessNow() || ! Event::query()->whereKey($eventId)->exists()) {
        return false;
    }

    return match ($user->role) {
        'operator', 'stream_operator' => in_array($eventId, $user->allowedEventIds(), true),
        'live_manager' => in_array($eventId, $user->allowedEventIds(), true)
            || $user->liveMonitoringEvents()->whereKey($eventId)->exists(),
        default => false,
    };
});

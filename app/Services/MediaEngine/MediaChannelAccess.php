<?php

namespace App\Services\MediaEngine;

use App\Models\User;

final class MediaChannelAccess
{
    public function canMonitor(User $user, int $eventId): bool
    {
        if (! $user->canAccessNow() || $user->trashed()) {
            return false;
        }

        if ($user->role === 'admin') {
            return true;
        }

        if ($user->role === 'live_manager') {
            return $user->liveMonitoringEvents()->whereKey($eventId)->exists();
        }

        return in_array($user->role, ['operator', 'stream_operator'], true)
            && in_array($eventId, $user->allowedEventIds(), true);
    }

    public function canManage(User $user): bool
    {
        return ! $user->trashed() && $user->canAccessNow() && $user->role === 'admin';
    }
}

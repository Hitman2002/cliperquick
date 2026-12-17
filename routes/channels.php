<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('events.{eventId}.clips', fn (User $user, int $eventId): bool => $user->isWorkspaceUser()
    && Event::query()->whereKey($eventId)->exists());

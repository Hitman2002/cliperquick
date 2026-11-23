<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('events.{eventId}.clips', fn (User $user, int $eventId): bool => $user->role === 'operator'
    && Event::query()->whereKey($eventId)->exists());

<?php

namespace App\Services;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class ClipTimelineChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(public readonly int $eventId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("events.{$this->eventId}.clips");
    }

    public function broadcastAs(): string
    {
        return 'clips.changed';
    }

    /** @return array{eventId: int} */
    public function broadcastWith(): array
    {
        return ['eventId' => $this->eventId];
    }
}

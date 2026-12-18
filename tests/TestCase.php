<?php

namespace Tests;

use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** @param Event|Clip|array<int, Event|Clip>|Collection<int, Event|Clip> $assignedEvents */
    protected function actingAsAssignedOperator(User $operator, Event|Clip|array|Collection $assignedEvents): static
    {
        $events = $assignedEvents instanceof Event || $assignedEvents instanceof Clip ? [$assignedEvents] : $assignedEvents;
        $eventIds = collect($events)
            ->map(fn (Event|Clip $item): int => $item instanceof Clip ? $item->event_id : $item->id)
            ->unique()
            ->all();
        $operator->assignedEvents()->syncWithoutDetaching($eventIds);

        $this->actingAs($operator);

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Guard against tests accidentally hitting real third-party APIs (e.g. SportsDataClient).
        Http::preventStrayRequests();
    }
}

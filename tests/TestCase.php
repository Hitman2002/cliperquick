<?php

namespace Tests;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsAssignedOperator(User $operator): static
    {
        $operator->assignedEvents()->sync(Event::query()->pluck('id')->all());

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

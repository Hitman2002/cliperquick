<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Guard against tests accidentally hitting real third-party APIs (e.g. SportsDataClient).
        Http::preventStrayRequests();
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MimirMp4SimulatorTest extends TestCase
{
    public function test_simulator_sends_mp4_url_without_ts_segments(): void
    {
        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        Http::preventStrayRequests();
        Http::fakeSequence()->push(['received' => true], 202);

        $this->artisan('mimir:simulate-mp4', [
            'url' => 'https://cliperquick.com/simulator-media/cry-new-60s.mp4',
            '--id' => 'sim-mp4-test',
        ])->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/mimir_stream')
            && $request->hasHeader('Authorization', 'Bearer '.str_repeat('m', 64))
            && $request->data() === [
                'ID' => 'sim-mp4-test',
                'URL' => 'https://cliperquick.com/simulator-media/cry-new-60s.mp4',
                'Segments' => [],
            ]);
    }

    public function test_dry_run_does_not_send_mp4_callback(): void
    {
        Http::preventStrayRequests();

        $this->artisan('mimir:simulate-mp4', [
            'url' => 'https://cliperquick.com/simulator-media/cry-new-60s.mp4',
            '--id' => 'sim-mp4-dry',
            '--dry-run' => true,
        ])->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_missing_api_key_prevents_sending_callback(): void
    {
        config(['services.mimir.api_key' => null]);
        Http::preventStrayRequests();

        $this->artisan('mimir:simulate-mp4', [
            'url' => 'https://video.example.test/match.mp4', '--id' => 'missing-key',
        ])->expectsOutput('MIMIR_API_KEY nije podešen.')->assertFailed();

        Http::assertNothingSent();
    }
}

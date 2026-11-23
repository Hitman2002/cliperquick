<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MimirSimulatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulator_sends_ordered_segments_and_completes_test_event(): void
    {
        config([
            'app.url' => 'https://cliperquick.com',
            'services.mimir.api_key' => str_repeat('m', 64),
            'services.mimir.segment_hosts' => ['cliperquick.com'],
            'services.streamcut.preview_base_url' => 'https://cliperquick.com/live-preview',
        ]);
        $directory = public_path('live-preview/simulator-test');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/segment_100.ts', 'first segment');
        File::put($directory.'/segment_101.ts', 'second segment');
        $event = Event::factory()->create(['streamcut_source_path' => 'temporary-source']);
        Http::preventStrayRequests();
        Http::fakeSequence()->push([], 202)->push([], 202)->push([], 202);

        try {
            $this->artisan('mimir:simulate', [
                'source' => 'simulator-test', '--event' => $event->id,
                '--id' => 'sim-test-123', '--count' => 2, '--interval' => 0,
            ])->assertSuccessful();

            Http::assertSentCount(3);
            Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/mimir_stream')
                && $request->hasHeader('Authorization', 'Bearer '.str_repeat('m', 64))
                && $request->data()['ID'] === 'sim-test-123'
                && $request->data()['Segments'] === [[
                    'id' => 0,
                    'url' => 'https://cliperquick.com/live-preview/simulator-test/segment_100.ts',
                ]]
                && isset($request->data()['event_start']));
            Http::assertSent(fn ($request) => $request->data()['Segments'] === [[
                'id' => 1,
                'url' => 'https://cliperquick.com/live-preview/simulator-test/segment_101.ts',
            ]] && $request->hasHeader('Authorization', 'Bearer '.str_repeat('m', 64)));
            Http::assertSent(fn ($request) => $request->data()['status'] === 'completed'
                && $request->hasHeader('Authorization', 'Bearer '.str_repeat('m', 64))
                && $request->data()['Segments'] === []);
            $this->assertSame(
                'https://cliperquick.com/live-preview/mimir-'.substr(hash('sha256', 'sim-test-123'), 0, 24).'/index.m3u8',
                $event->fresh()->stream_url,
            );
            $this->assertNull($event->fresh()->streamcut_source_path);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_dry_run_does_not_change_event_or_send_requests(): void
    {
        config([
            'app.url' => 'https://cliperquick.com',
            'services.mimir.segment_hosts' => ['cliperquick.com'],
        ]);
        $directory = public_path('live-preview/simulator-test');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/segment_100.ts', 'first segment');
        $event = Event::factory()->create(['stream_url' => 'https://example.test/original.m3u8']);
        Http::preventStrayRequests();

        try {
            $this->artisan('mimir:simulate', [
                'source' => 'simulator-test', '--event' => $event->id,
                '--id' => 'sim-dry-run', '--count' => 1, '--dry-run' => true,
            ])->assertSuccessful();

            Http::assertNothingSent();
            $this->assertSame('https://example.test/original.m3u8', $event->fresh()->stream_url);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}

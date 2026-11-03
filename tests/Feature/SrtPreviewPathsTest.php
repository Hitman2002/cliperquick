<?php

namespace Tests\Feature;

use App\EventStatus;
use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SrtPreviewPathsTest extends TestCase
{
    use RefreshDatabase;

    public function test_watcher_receives_only_paths_for_current_srt_events(): void
    {
        $owner = User::factory()->create();
        $stream = Stream::query()->create([
            'user_id' => $owner->id,
            'name' => 'SRT',
            'protocol' => 'srt',
            'url' => 'srt://136.243.38.221:8890?streamid=publish:ips-liv-2',
        ]);
        Event::factory()->create([
            'kickoff_at' => now()->subMinutes(10),
            'streamcut_stream_id' => $stream->id,
            'streamcut_source_path' => 'ips-liv-2',
        ]);
        Event::factory()->create([
            'kickoff_at' => now()->subMinutes(20),
            'streamcut_stream_id' => $stream->id,
            'streamcut_source_path' => 'ips-liv-2',
        ]);
        Event::factory()->create([
            'kickoff_at' => now()->subDays(2),
            'streamcut_stream_id' => $stream->id,
            'streamcut_source_path' => 'old-match',
        ]);
        Event::factory()->create([
            'kickoff_at' => now()->subMinutes(10),
            'status' => EventStatus::Finished,
            'streamcut_stream_id' => $stream->id,
            'streamcut_source_path' => 'finished-match',
        ]);

        $this->artisan('streamcut:preview-paths')
            ->expectsOutput('["ips-liv-2"]')
            ->assertSuccessful();
    }
}

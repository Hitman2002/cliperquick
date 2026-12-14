<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Models\Clip;
use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LiveMonitoringClipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_manager_receives_external_clip_times_only_for_displayed_streams(): void
    {
        $manager = User::factory()->create(['role' => 'live_manager']);
        $ownStream = Stream::query()->create(['user_id' => $manager->id, 'name' => 'A', 'protocol' => 'hls', 'url' => 'https://example.test/a.m3u8']);
        $otherStream = Stream::query()->create(['user_id' => User::factory()->create()->id, 'name' => 'B', 'protocol' => 'hls', 'url' => 'https://example.test/b.m3u8']);
        $ownEvent = Event::factory()->create(['stream_id' => $ownStream->id, 'stream_url' => $ownStream->url]);
        $otherEvent = Event::factory()->create(['stream_id' => $otherStream->id, 'stream_url' => $otherStream->url]);
        $clip = Clip::factory()->create(['event_id' => $ownEvent->id, 'status' => ClipStatus::Pending, 'source_video_url' => $ownStream->url]);
        Clip::factory()->create(['event_id' => $otherEvent->id, 'status' => ClipStatus::Pending]);
        Clip::factory()->create(['event_id' => $ownEvent->id, 'status' => ClipStatus::Declined]);

        DB::table('streamcut_jobs')->insert(['id' => 'test-job', 'event_id' => $ownEvent->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('streamcut_highlights')->insert([
            'event_id' => $ownEvent->id,
            'job_id' => 'test-job',
            'highlight_key' => str_repeat('a', 64),
            'external_id' => 'external/1',
            'variant' => 'main',
            'seq' => 1,
            'state' => 'final',
            'payload' => json_encode(['inUtc' => '2026-12-14T12:00:00.000Z', 'outUtc' => '2026-12-14T12:00:08.000Z', 'inSec' => 120, 'outSec' => 128]),
            'clip_id' => $clip->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)->get(route('operator.live-monitoring.clips'))
            ->assertOk()
            ->assertJsonCount(1, 'clips')
            ->assertJsonPath('clips.0.id', $clip->id)
            ->assertJsonPath('clips.0.streamId', $ownStream->id)
            ->assertJsonPath('clips.0.approved', false)
            ->assertJsonPath('clips.0.startEpoch', 1797249600000)
            ->assertJsonPath('clips.0.endEpoch', 1797249608000)
            ->assertJsonPath('clips.0.startSeconds', 120);
    }

    public function test_clip_feed_is_restricted_to_live_managers(): void
    {
        $this->get(route('operator.live-monitoring.clips'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('operator.live-monitoring.clips'))->assertForbidden();
    }
}

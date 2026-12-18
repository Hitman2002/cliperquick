<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\ClipProxyPreviewService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StreamcutContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_choose_context_length_for_each_event(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create();
        $this->assertSame(30, $event->fineCutBeforeSeconds());
        $this->assertSame(30, $event->fineCutAfterSeconds());

        $this->actingAs($admin)->patch(route('admin.events.fine-cut.update', $event), [
            'fine_cut_before_seconds' => 15,
            'fine_cut_after_seconds' => 25,
        ])->assertRedirect();

        $this->assertSame(15, $event->fresh()->fineCutBeforeSeconds());
        $this->assertSame(25, $event->fresh()->fineCutAfterSeconds());
    }

    public function test_operator_gets_context_and_approval_exports_selected_interval(): void
    {
        Http::fake();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'fine_cut_before_seconds' => 20, 'fine_cut_after_seconds' => 20,
            'stream_url' => 'http://127.0.0.1:8000/live-preview/test/index.m3u8',
        ]);
        $operator->assignedEvents()->attach($event);
        $oldPath = 'approved-clips/'.$event->id.'/11111111-1111-4111-8111-111111111111.mp4';
        $contextPath = 'approved-clips/'.$event->id.'/22222222-2222-4222-8222-222222222222/index.m3u8';
        $finalPath = 'approved-clips/'.$event->id.'/33333333-3333-4333-8333-333333333333.mp4';
        Storage::disk('local')->put($oldPath, 'original');
        Storage::disk('local')->put($contextPath, 'context');
        Storage::disk('local')->put(dirname($contextPath).'/segment-00000.ts', 'segment');
        Storage::disk('local')->put($finalPath, 'final');
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Pending, 'type' => ClipType::Save,
            'team_name' => $event->home_team, 'player_name' => null,
            'video_path' => $oldPath, 'source_video_url' => $event->stream_url,
            'duration_seconds' => 12,
        ]);
        $in = CarbonImmutable::now()->subMinute();
        $jobId = '1234567890abcdef';
        DB::table('streamcut_jobs')->insert([
            'id' => $jobId, 'event_id' => $event->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('streamcut_highlights')->insert([
            'event_id' => $event->id, 'job_id' => $jobId,
            'highlight_key' => hash('sha256', $jobId."\0".'test/main'),
            'external_id' => 'test/main', 'group_id' => 'test', 'variant' => 'main',
            'seq' => 2, 'state' => 'final', 'clip_id' => $clip->id,
            'payload' => json_encode([
                'inUtc' => $in->toIso8601String(),
                'outUtc' => $in->addSeconds(12)->toIso8601String(),
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()
            ->andReturn(['path' => $contextPath, 'cut_in' => 0, 'cut_out' => 52]);
        $this->mock(ClipProxyPreviewService::class)
            ->shouldReceive('ensure')->andReturn(['path' => $contextPath, 'cut_offset' => 0.0]);
        app(ClipArchiveService::class)->shouldReceive('trimStoredContext')->once()
            ->withArgs(fn (Clip $value, int $start, int $end) => $value->id === $clip->id && $start === 18 && $end === 34)
            ->andReturn($finalPath);
        app(ClipArchiveService::class)->shouldReceive('deleteArchivedMedia')->once()->with($oldPath)->andReturnNull();

        $this->actingAs($operator)->post(route('operator.clips.context', $clip))
            ->assertOk()->assertJsonPath('cutIn', 20)->assertJsonPath('cutOut', 32)
            ->assertJsonPath('format', 'hls');
        $this->assertSame($contextPath, $clip->fresh()->context_video_path);
        $this->get(route('operator.clips.context.hls', [$clip, 'index.m3u8']))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');
        $this->get(route('operator.clips.context.hls', [$clip, 'segment-00000.ts']))->assertOk()
            ->assertHeader('Content-Type', 'video/mp2t');
        $this->get(route('operator.clips.context.hls', [$clip, '..']))->assertNotFound();

        $this->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve', 'type' => ClipType::Save->value,
            'team_name' => $event->home_team, 'rating' => 5,
            'cut_in_seconds' => 18, 'cut_out_seconds' => 34,
        ])->assertRedirect();

        $clip->refresh();
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame(16, $clip->duration_seconds);
        $this->assertSame($finalPath, $clip->video_path);
        $this->assertTrue(Storage::disk('local')->exists($contextPath));
    }
}

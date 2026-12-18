<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Exceptions\ClipArchiveException;
use App\Jobs\ArchiveManualClip;
use App\Jobs\DeleteReplacedClipMedia;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\FinalHighlightStorage;
use App\Services\FinishClipReplacement;
use App\Services\MimirApprovalLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FinishClipReplacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_finish_clip_replaces_old_only_after_video_is_ready(): void
    {
        Http::fake();
        Queue::fake();
        config()->set('services.final_highlights.enabled', false);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);
        $oldClip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'player_name' => 'Stari Igrac',
            'video_path' => "approved-clips/{$event->id}/old.mp4",
        ]);

        $response = $this->actingAs($operator)->postJson(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'player_name' => 'Doradjeni Igrac',
            'rating' => 7,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
            'replace_clip_id' => $oldClip->id,
        ])->assertAccepted()->assertJsonPath('status', 'processing');

        $newClip = $event->clips()->whereKeyNot($oldClip->id)->sole();
        $this->assertSame(ClipStatus::Processing, $newClip->status);
        $this->assertModelExists($oldClip);
        Queue::assertPushed(ArchiveManualClip::class, fn (ArchiveManualClip $job) => $job->clipId === $newClip->id && $job->replaceClipId === $oldClip->id);

        $newPath = "approved-clips/{$event->id}/new.mp4";
        $this->mock(ClipArchiveService::class, function ($mock) use ($newPath): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()->andReturn($newPath);
        });
        (new ArchiveManualClip($newClip->id, $oldClip->id))->handle(
            app(ClipArchiveService::class),
            app(MimirApprovalLogger::class),
            app(FinalHighlightStorage::class),
            app(FinishClipReplacement::class),
        );

        $this->assertModelMissing($oldClip);
        $this->assertSame(ClipStatus::Approved, $newClip->fresh()->status);
        $this->assertSame($newPath, $newClip->fresh()->video_path);
        Queue::assertPushed(DeleteReplacedClipMedia::class, fn (DeleteReplacedClipMedia $job) => $job->videoPath === $oldClip->video_path);
        $this->get($response->json('status_url'))->assertOk()->assertJsonPath('status', 'approved');
        $this->get(route('operator.events.show', $event))->assertOk()
            ->assertSee('Doradjeni Igrac')->assertDontSee('Stari Igrac');
    }

    public function test_old_finish_clip_remains_when_new_video_fails(): void
    {
        Queue::fake();
        config()->set('services.final_highlights.enabled', false);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $oldClip = Clip::factory()->for($event)->create(['status' => ClipStatus::Approved]);
        $newClip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Processing,
            'source_video_url' => $event->first_half_mp4_url,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
        ]);
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()->andThrow(new ClipArchiveException('Izvor nije dostupan.'));
        });

        (new ArchiveManualClip($newClip->id, $oldClip->id))->handle(
            app(ClipArchiveService::class),
            app(MimirApprovalLogger::class),
            app(FinalHighlightStorage::class),
            app(FinishClipReplacement::class),
        );

        $this->assertModelExists($oldClip);
        $this->assertSame(ClipStatus::Failed, $newClip->fresh()->status);
        Queue::assertNotPushed(DeleteReplacedClipMedia::class);
    }

    public function test_clip_from_another_event_cannot_be_replaced(): void
    {
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);
        $otherClip = Clip::factory()->for(Event::factory())->create(['status' => ClipStatus::Approved]);

        $this->actingAs($operator)->postJson(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
            'replace_clip_id' => $otherClip->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('replace_clip_id');

        $this->assertSame(0, $event->clips()->count());
        Queue::assertNotPushed(ArchiveManualClip::class);
    }

    public function test_old_video_and_context_are_removed_by_cleanup_job(): void
    {
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('deleteArchivedMedia')->once()->with('approved-clips/1/old.mp4');
            $mock->shouldReceive('deleteArchivedMedia')->once()->with('approved-clips/1/context/index.m3u8');
        });

        (new DeleteReplacedClipMedia('approved-clips/1/old.mp4', 'approved-clips/1/context/index.m3u8'))
            ->handle(app(ClipArchiveService::class));
    }
}

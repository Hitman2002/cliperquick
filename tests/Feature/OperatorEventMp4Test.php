<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Jobs\ArchiveManualClip;
use App\Jobs\SendMimirApprovedClip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\FinalHighlightStorage;
use App\Services\FinishClipReplacement;
use App\Services\MimirApprovalLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperatorEventMp4Test extends TestCase
{
    use RefreshDatabase;

    public function test_manual_clip_saves_pivot_relative_to_final_video(): void
    {
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);
        $data = [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
            'pivot_milliseconds' => 4250,
        ];

        $this->actingAs($operator)->postJson(route('operator.events.clips.store', $event), $data)->assertAccepted();
        $this->assertSame(4250, $event->clips()->sole()->pivot_milliseconds);

        $this->postJson(route('operator.events.clips.store', $event), [...$data, 'pivot_milliseconds' => 10001])
            ->assertUnprocessable()->assertJsonValidationErrors('pivot_milliseconds');
        $this->assertSame(1, $event->clips()->count());
    }

    public function test_manual_clip_is_queued_and_can_be_checked_without_reloading_the_event(): void
    {
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);

        $response = $this->actingAs($operator)->postJson(route('operator.events.clips.store', $event), [
            'type' => 'score_change',
            'team_name' => $event->home_team,
            'player_name' => 'Test Player',
            'rating' => 7,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
        ])->assertStatus(202)->assertJsonPath('status', 'processing');

        $clip = $event->clips()->sole();
        $this->assertSame(ClipType::ScoreChange, $clip->type);
        $this->assertSame(ClipStatus::Processing, $clip->status);
        $this->assertNull($clip->video_path);
        Queue::assertPushedOn('clips', ArchiveManualClip::class);
        $this->get($response->json('status_url'))->assertOk()->assertJsonPath('status', 'processing');

        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()->andReturn('approved-clips/1/123e4567-e89b-12d3-a456-426614174000.mp4');
        });
        MimirStream::query()->create(['mimir_id' => 'manual-mp4-recording', 'url' => $event->first_half_mp4_url]);
        (new ArchiveManualClip($clip->id))->handle(app(ClipArchiveService::class), app(MimirApprovalLogger::class), app(FinalHighlightStorage::class), app(FinishClipReplacement::class));
        Queue::assertPushed(SendMimirApprovedClip::class);

        $this->get($response->json('status_url'))->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('title', 'Test Player');
        $otherEvent = Event::factory()->create();
        $this->get(route('operator.events.clips.status', [$otherEvent, $clip]))->assertNotFound();
    }

    public function test_football_event_shows_new_mimir_types_in_clip_selector(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('<option value="score_change"', false)
            ->assertSee('<option value="penalty_awarded"', false)
            ->assertSee('<option value="video_assistant_referee_over"', false)
            ->assertSee('<option value="match_ended"', false);
    }

    public function test_failed_background_cut_is_not_shown_as_approved(): void
    {
        Http::fake();
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);
        $response = $this->actingAs($operator)->postJson(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
        ])->assertStatus(202);
        $clip = $event->clips()->sole();
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()->andThrow(new ClipArchiveException('MP4 izvor nije dostupan.'));
        });
        (new ArchiveManualClip($clip->id))->handle(app(ClipArchiveService::class), app(MimirApprovalLogger::class), app(FinalHighlightStorage::class), app(FinishClipReplacement::class));
        Queue::assertNotPushed(SendMimirApprovedClip::class);

        $this->get($response->json('status_url'))->assertOk()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('error', 'MP4 izvor nije dostupan.');
        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()->assertDontSee('data-open-approved-clip data-clip-id="'.$clip->id.'"', false);
    }

    public function test_live_stream_cut_uses_the_same_background_flow(): void
    {
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/live.m3u8']);
        $operator->assignedEvents()->attach($event);
        $response = $this->actingAs($operator)->postJson(route('operator.events.clips.store', $event), [
            'type' => 'save',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 115,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
        ])->assertStatus(202);
        $clip = $event->clips()->sole();

        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archive')->once()->andReturn('approved-clips/1/123e4567-e89b-12d3-a456-426614174000.mp4');
        });
        (new ArchiveManualClip($clip->id))->handle(app(ClipArchiveService::class), app(MimirApprovalLogger::class), app(FinalHighlightStorage::class), app(FinishClipReplacement::class));

        $this->get($response->json('status_url'))->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_admin_can_create_an_event_with_mp4_halves_without_hls(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/competitions/2' => Http::response(['data' => ['id' => 2, 'name' => 'Premier League']]),
            '*/clubs/101' => Http::response(['data' => ['id' => 101, 'name' => 'Ipswich Town']]),
            '*/clubs/102' => Http::response(['data' => ['id' => 102, 'name' => 'Liverpool']]),
        ]);
        $operator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            'event_date' => '2026-11-05',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'first_half_mp4_url' => 'https://video.example.test/first.mp4',
            'second_half_mp4_url' => 'https://video.example.test/second.mp4',
        ])->assertRedirect()->assertSessionHas('status', 'Event je kreiran.');

        $event = Event::query()->sole();
        $this->assertNull($event->stream_url);
        $this->assertSame('https://video.example.test/first.mp4', $event->first_half_mp4_url);
        $this->assertSame('https://video.example.test/second.mp4', $event->second_half_mp4_url);
    }

    public function test_operator_can_attach_two_mp4_halves_and_choose_them_on_event_page(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $operator->assignedEvents()->attach($event);
        $first = 'https://video.example.test/first.mp4';
        $second = 'https://video.example.test/second.mp4';

        $this->actingAs($operator)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-02',
            'event_time' => '20:30',
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'first_half_mp4_url' => $first,
            'second_half_mp4_url' => $second,
        ])->assertRedirect(route('operator.events.show', $event));

        $event->refresh();
        $this->assertSame($first, $event->first_half_mp4_url);
        $this->assertSame($second, $event->second_half_mp4_url);
        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('src="'.$first.'"', false)
            ->assertSee('data-url="'.$second.'"', false)
            ->assertSee('Prvo poluvreme')
            ->assertSee('Drugo poluvreme');
    }

    public function test_operator_can_attach_received_mimir_ts_playlist_to_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $operator->assignedEvents()->attach($event);
        $recording = MimirStream::query()->create([
            'mimir_id' => 'incoming-ts-1',
            'url' => null,
            'playlist_url' => 'http://127.0.0.1:8000/live-preview/mimir-123/index.m3u8',
        ]);

        $this->actingAs($operator)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-02',
            'event_time' => '20:30',
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'mimir_id' => $recording->mimir_id,
        ])->assertRedirect(route('operator.events.show', $event));

        $this->assertSame($recording->playlist_url, $event->fresh()->stream_url);
        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()->assertSee('data-hls-url="'.$recording->playlist_url.'"', false);
    }

    public function test_manual_cut_archives_selected_second_half_mp4(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'first_half_mp4_url' => 'https://video.example.test/first.mp4',
            'second_half_mp4_url' => 'https://video.example.test/second.mp4',
        ]);
        $operator->assignedEvents()->attach($event);
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldNotReceive('archive');
            $mock->shouldReceive('archiveRemoteMp4')->once()
                ->withArgs(fn ($event, $url, $start, $end) => $url === $event->second_half_mp4_url && $start === 100.0 && $end === 120.0)
                ->andReturn('approved-clips/1/123e4567-e89b-12d3-a456-426614174000.mp4');
        });

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'player_name' => 'Mateta, Jean-Philippe',
            'rating' => 8,
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 120,
            'occurred_at' => '2026-11-02T21:17:00.000Z',
            'source_video_url' => $event->second_half_mp4_url,
        ])->assertRedirect(route('operator.events.show', $event));

        $clip = $event->clips()->sole();
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame('Mateta, Jean-Philippe', $clip->player_name);
        $this->assertSame(8, $clip->rating);
        $this->assertSame($event->second_half_mp4_url, $clip->source_video_url);
        $this->assertSame("approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4", $clip->video_path);
        $this->assertSame("approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.jpg", $clip->posterPath());
        $this->assertSame(100, $clip->cut_in_seconds);
        $this->assertSame(120, $clip->cut_out_seconds);

        Storage::fake('local');
        Storage::disk('local')->put($clip->posterPath(), 'jpeg data');
        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-open-approved-clip data-clip-id="'.$clip->id.'"', false)
            ->assertSee('data-match-marker data-pivot-ms="" data-clip-id="'.$clip->id.'"', false)
            ->assertSee(route('operator.clips.poster', $clip), false);
        $this->actingAs($operator)->get(route('operator.clips.poster', $clip))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_manual_cut_rejects_an_mp4_from_another_event(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => 'https://video.example.test/foreign.mp4',
        ])->assertSessionHasErrors('source_video_url');

        $this->assertSame(0, $event->clips()->count());
    }

    public function test_failed_mp4_cut_does_not_approve_or_log_a_clip(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()
                ->andThrow(new ClipArchiveException('MP4 izvor nije dostupan.'));
        });
        $this->mock(MimirApprovalLogger::class, function ($mock): void {
            $mock->shouldNotReceive('record');
        });

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
        ])->assertSessionHasErrors('cut_in_seconds');

        $this->assertSame(0, $event->clips()->count());
    }

    public function test_manual_cut_rejects_rating_outside_one_to_ten(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'rating' => 11,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-02T20:35:00.000Z',
            'source_video_url' => $event->first_half_mp4_url,
        ])->assertSessionHasErrors('rating');

        $this->assertSame(0, $event->clips()->count());
    }
}

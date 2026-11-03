<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class OperatorEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_sees_event_cards_on_events_page(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        Event::factory()->finished()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'competition' => 'World Cup 2026',
        ]);

        $this->actingAs($operator)->get('/operator/events')
            ->assertOk()
            ->assertSee('Spain – Argentina')
            ->assertSee('World Cup 2026');
    }

    public function test_events_can_be_filtered_by_team(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        Event::factory()->create(['home_team' => 'France', 'away_team' => 'England']);
        Event::factory()->create(['home_team' => 'Brazil', 'away_team' => 'Germany']);

        $response = $this->actingAs($operator)->get('/operator/events?team=France');

        $response->assertOk()
            ->assertSee('France – England')
            ->assertDontSee('Brazil – Germany');
    }

    public function test_events_page_shows_empty_state_when_filters_match_nothing(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        Event::factory()->create(['home_team' => 'France', 'away_team' => 'England']);

        $this->actingAs($operator)->get('/operator/events?team=Nonexistent')
            ->assertOk()
            ->assertSee('Nema događaja za izabrane filtere');
    }

    public function test_event_date_filter_uses_utc_calendar_day(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        Event::factory()->create([
            'home_team' => 'Late Match',
            'kickoff_at' => '2026-11-01 23:30:00',
        ]);

        $this->actingAs($operator)->get('/operator/events?from=2026-11-01&to=2026-11-01')
            ->assertOk()
            ->assertSee('Late Match –');
        $this->get('/operator/events?from=2026-11-02&to=2026-11-02')
            ->assertOk()
            ->assertDontSee('Late Match –');
    }

    public function test_operator_can_open_event_detail_page(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->finished()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
        ]);

        $this->actingAs($operator)->get("/operator/events/{$event->id}")
            ->assertOk()
            ->assertSee('Spain')
            ->assertSee('Argentina');
    }

    public function test_guest_cannot_open_event_detail_page(): void
    {
        $event = Event::factory()->create();

        $this->get("/operator/events/{$event->id}")->assertRedirect('/login');
    }

    public function test_event_page_lists_only_approved_clips_from_that_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        Clip::factory()->for($event)->create(['type' => ClipType::Goal, 'status' => ClipStatus::Approved, 'player_name' => 'Approved Player']);
        Clip::factory()->for($event)->create(['type' => ClipType::Goal, 'status' => ClipStatus::Pending, 'player_name' => 'Pending Player']);
        Clip::factory()->for(Event::factory())->create(['type' => ClipType::Goal, 'status' => ClipStatus::Approved, 'player_name' => 'Other Player']);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Approved Player')
            ->assertDontSee('Pending Player')
            ->assertDontSee('Other Player');
    }

    public function test_match_timeline_marks_approved_and_pending_clips_from_this_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        Clip::factory()->for($event)->create(['minute' => 28, 'status' => ClipStatus::Approved]);
        Clip::factory()->for($event)->create(['minute' => 62, 'status' => ClipStatus::Pending]);
        Clip::factory()->for($event)->create(['minute' => 74, 'status' => ClipStatus::Declined]);
        Clip::factory()->for(Event::factory())->create(['minute' => 81, 'status' => ClipStatus::Approved]);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-match-track', false)
            ->assertSee('data-fine-track', false)
            ->assertSee('data-minute="28"', false)
            ->assertSee('data-minute="62"', false)
            ->assertDontSee('data-minute="74"', false)
            ->assertDontSee('data-minute="81"', false);
    }

    public function test_approved_clip_marker_exposes_both_cut_edges_for_the_precise_timeline(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'source_video_url' => $event->stream_url,
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 120,
            'duration_seconds' => 20,
            'occurred_at' => '2026-11-01 12:02:00',
        ]);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-approved="1"', false)
            ->assertSee('data-cut-out="120"', false)
            ->assertSee('data-end-epoch="1793534520000"', false);
    }

    public function test_admin_can_connect_an_hls_stream_to_an_event(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create();

        $this->actingAs($admin)->get(route('admin'))
            ->assertOk()
            ->assertSee($event->home_team)
            ->assertSee('Sačuvaj izvor');

        $this->actingAs($admin)->patch(route('admin.events.stream.update', $event), [
            'stream_url' => 'https://video.example.test/match.m3u8?token=signed',
        ])->assertRedirect();

        $this->assertSame('https://video.example.test/match.m3u8?token=signed', $event->fresh()->stream_url);
    }

    public function test_operator_cannot_see_or_change_hls_configuration(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/original.m3u8']);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertDontSee('Podešavanje HLS izvora')
            ->assertDontSee('Sačuvaj izvor');

        $this->actingAs($operator)->patch(route('admin.events.stream.update', $event), [
            'stream_url' => 'https://video.example.test/changed.m3u8',
        ])->assertForbidden();

        $this->actingAs($operator)->patch("/operator/events/{$event->id}/stream", [
            'stream_url' => 'https://video.example.test/changed.m3u8',
        ])->assertNotFound();

        $this->assertSame('https://video.example.test/original.m3u8', $event->fresh()->stream_url);
    }

    public function test_precise_cut_immediately_creates_an_approved_clip_on_the_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/match.m3u8',
            'streamcut_sport_event_id' => null,
            'streamcut_start_job_id' => null,
        ]);
        $videoPath = "approved-clips/{$event->id}/saved.mp4";
        $this->mock(ClipArchiveService::class, function (MockInterface $mock) use ($videoPath): void {
            $mock->shouldReceive('archive')->once()->andReturn($videoPath);
        });

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'minute' => 42,
            'cut_in_seconds' => 2400,
            'cut_out_seconds' => 2421,
            'occurred_at' => '2026-11-01T12:42:00.000Z',
        ])->assertRedirect(route('operator.events.show', $event))
            ->assertSessionHas('status', 'Klip je sačuvan i odobren.');

        $clip = $event->clips()->sole();
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame(21, $clip->duration_seconds);
        $this->assertSame($event->stream_url, $clip->source_video_url);
        $this->assertSame($videoPath, $clip->video_path);
        $this->assertSame(2400, $clip->cut_in_seconds);
        $this->assertSame(2421, $clip->cut_out_seconds);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertViewHas('pendingCount', 0)
            ->assertSee('data-open-approved-clip data-clip-id="'.$clip->id.'"', false)
            ->assertSee('data-match-marker data-clip-id="'.$clip->id.'"', false);
    }

    public function test_manual_cut_is_not_approved_when_video_cannot_be_archived(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        $this->mock(ClipArchiveService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('archive')->once()->andThrow(new ClipArchiveException('Snimak je istekao.'));
        });

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 2400,
            'cut_out_seconds' => 2421,
            'occurred_at' => '2026-11-01T12:42:00.000Z',
        ])->assertSessionHasErrors(['cut_in_seconds']);

        $this->assertSame(0, $event->clips()->count());
    }

    public function test_operator_can_stream_an_archived_clip_but_guest_cannot(): void
    {
        Http::fake();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['source_video_url' => 'https://video.example.test/live.m3u8']);
        $clip->update(['video_path' => "approved-clips/{$clip->event_id}/123e4567-e89b-12d3-a456-426614174000.mp4"]);
        Storage::disk('local')->put($clip->video_path, 'mp4 data');

        $this->get(route('operator.clips.video', $clip))->assertRedirect('/login');
        $this->actingAs($operator)->get(route('operator.clips.video', $clip))
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');
        $this->withHeader('Range', 'bytes=2-4')->get(route('operator.clips.video', $clip))
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 2-4/8');
        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $clip->id]))
            ->assertOk()
            ->assertSee('src="'.route('operator.clips.video', $clip).'"', false)
            ->assertDontSee('data-hls-url="'.$clip->source_video_url.'"', false);
    }

    public function test_older_live_cut_without_video_is_not_presented_as_playable(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/live.m3u8']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'source_video_url' => $event->stream_url,
            'video_path' => null,
            'cut_in_seconds' => 610,
            'cut_out_seconds' => 633,
        ]);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Video fajl nije sačuvan');
        $this->get(route('operator.storage.show', $event))
            ->assertOk()
            ->assertSee('Video fajl nije dostupan')
            ->assertDontSee('data-hls-url="'.$clip->source_video_url.'"', false);
    }

    public function test_manual_cut_rejects_invalid_team_and_cut_points(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => 'Unrelated team',
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 90,
            'occurred_at' => '2026-11-01T12:42:00.000Z',
        ])->assertSessionHasErrors(['team_name', 'cut_out_seconds']);

        $this->assertSame(0, $event->clips()->count());
    }

    public function test_event_poster_shows_club_logos_resolved_from_sports_data_api(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);

        Http::fake([
            '*/search*' => Http::response(['data' => [
                ['type' => 'club', 'id' => 34, 'display_name' => 'Manchester City'],
            ]]),
            '*/clubs/34' => Http::response(['data' => [
                'id' => 34,
                'name' => 'Manchester City',
                'stadium_name' => 'Etihad Stadium',
                'logo_url' => 'https://media.api-sports.io/football/teams/50.png',
            ]]),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Manchester City', 'away_team' => 'Manchester United']);

        $this->actingAs($operator)->get("/operator/events/{$event->id}")
            ->assertOk()
            ->assertSee('https://media.api-sports.io/football/teams/50.png', false)
            ->assertSee('Etihad Stadium');
    }
}

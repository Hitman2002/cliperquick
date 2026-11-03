<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\MimirApprovalLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperatorClipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_approving_clip_logs_mimir_json_with_received_recording_id_and_milliseconds(): void
    {
        Http::fake();
        Storage::fake('local');
        $logFile = tempnam(sys_get_temp_dir(), 'send_mimir_');
        config(['logging.channels.send_mimir.path' => $logFile]);
        Log::forgetChannel('send_mimir');

        try {
            $event = Event::factory()->create(['stream_url' => 'https://example.com/recording.mp4']);
            $clip = Clip::factory()->for($event)->create([
                'status' => ClipStatus::Pending,
                'type' => ClipType::Goal,
                'team_name' => $event->home_team,
                'player_name' => 'Pedri',
                'source_video_url' => 'https://example.com/recording.mp4',
                'cut_in_seconds' => 42,
                'cut_out_seconds' => 60,
            ]);
            $archivedPath = "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4";
            $this->mock(ClipArchiveService::class, function ($mock) use ($archivedPath): void {
                $mock->shouldReceive('archiveRemoteMp4')->once()
                    ->withArgs(fn ($event, $url, $start, $end) => $url === 'https://example.com/recording.mp4' && $start === 42 && $end === 60)
                    ->andReturnUsing(function () use ($archivedPath): string {
                        Storage::disk('local')->put($archivedPath, 'mp4 data');

                        return $archivedPath;
                    });
            });

            $this->postJson('/api/mimir_stream', [
                'ID' => '48bbfa00-9472-4467-9f75-c0c9466eb2ae',
                'URL' => 'https://example.com/recording.mp4',
                'Segments' => [],
            ])->assertAccepted();

            $operator = User::factory()->create(['role' => 'operator']);
            $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
                'decision' => 'approve',
                'type' => ClipType::Goal->value,
                'team_name' => $event->home_team,
                'player_name' => 'Pedri',
                'rating' => 5,
                'cut_in_seconds' => 42,
                'cut_out_seconds' => 60,
            ])->assertRedirect();

            $lines = array_values(array_filter(explode("\n", trim(file_get_contents($logFile)))));
            $this->assertCount(1, $lines);
            $this->assertSame($archivedPath, $clip->fresh()->video_path);
            $this->assertSame([
                'id' => '48bbfa00-9472-4467-9f75-c0c9466eb2ae',
                'start' => 42000,
                'end' => 60000,
                'hl_name' => 'Pedri',
                'hl_type' => 'goal',
            ], json_decode($lines[0], true));
        } finally {
            Log::forgetChannel('send_mimir');
            @unlink($logFile);
        }
    }

    public function test_null_url_mimir_recording_is_used_when_approving_a_clip(): void
    {
        $this->postJson('/api/mimir_stream', [
            'ID' => 'recording-without-url',
            'URL' => null,
            'Segments' => [],
        ])->assertAccepted();

        $clip = Clip::factory()->create();
        $this->assertSame('recording-without-url', app(MimirApprovalLogger::class)->recordingIdFor($clip));
    }

    public function test_mimir_recording_id_is_resolved_from_attached_ts_playlist(): void
    {
        $playlistUrl = 'http://127.0.0.1:8000/live-preview/mimir-test/index.m3u8';
        MimirStream::query()->create(['mimir_id' => 'ts-recording-1', 'playlist_url' => $playlistUrl]);
        $event = Event::factory()->create(['stream_url' => $playlistUrl]);
        $clip = Clip::factory()->for($event)->create(['source_video_url' => $playlistUrl]);

        $this->assertSame('ts-recording-1', app(MimirApprovalLogger::class)->recordingIdFor($clip));
    }

    public function test_failed_mp4_cut_keeps_combo_clip_pending_without_mimir_log(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Pending,
            'source_video_url' => $event->first_half_mp4_url,
            'cut_in_seconds' => 42,
            'cut_out_seconds' => 60,
            'video_path' => null,
        ]);
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()
                ->andThrow(new ClipArchiveException('MP4 izvor nije dostupan.'));
        });
        $this->mock(MimirApprovalLogger::class, function ($mock): void {
            $mock->shouldNotReceive('record');
        });

        $this->actingAs($operator)->patch(route('operator.clips.approve', $clip))
            ->assertSessionHasErrors('cut_out_seconds');

        $this->assertSame(ClipStatus::Pending, $clip->fresh()->status);
        $this->assertNull($clip->fresh()->video_path);
    }

    public function test_operator_sees_clip_cards_on_clipers_combo_page(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create(['type' => ClipType::Goal, 'player_name' => 'Rice D.']);

        $this->actingAs($operator)->get('/operator/clipers-combo')
            ->assertOk()
            ->assertSee('Rice D.')
            ->assertSee('Gol')
            ->assertSee('data-open-modal="clip-'.$clip->id.'-modal"', false)
            ->assertSee('data-clip-editor', false)
            ->assertDontSee('<option value="">Izaberite tim</option>', false);
    }

    public function test_clip_card_title_uses_player_club_and_elapsed_stream_minute_for_both_mp4_halves(): void
    {
        Http::fake();

        $event = Event::factory()->create([
            'home_team' => 'Crystal Palace',
            'away_team' => 'Newcastle United',
            'first_half_mp4_url' => 'https://example.test/first.mp4',
            'second_half_mp4_url' => 'https://example.test/second.mp4',
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'team_name' => 'Newcastle United',
            'player_name' => 'Joelinton',
            'minute' => 30,
            'source_video_url' => $event->first_half_mp4_url,
            'cut_in_seconds' => 960,
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'team_name' => 'Crystal Palace',
            'player_name' => 'Mateta',
            'minute' => 4,
            'source_video_url' => $event->second_half_mp4_url,
            'cut_in_seconds' => 120,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/operator/clipers-combo')
            ->assertOk()
            ->assertSee('Joelinton (NEW) 16&#039;', false)
            ->assertSee('Mateta (CRY) 47&#039;', false);
    }

    public function test_clips_can_be_filtered_by_type_and_team(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        Clip::factory()->for($event)->create(['type' => ClipType::Goal, 'team_name' => 'Spain', 'player_name' => 'Pedri']);
        Clip::factory()->for($event)->create(['type' => ClipType::Card, 'team_name' => 'Argentina', 'player_name' => 'Musiala J.']);

        $response = $this->actingAs($operator)->get('/operator/clipers-combo?type=goal&team=Spain');

        $response->assertOk()
            ->assertSee('Pedri')
            ->assertDontSee('Musiala J.');
    }

    public function test_clips_page_shows_empty_state_when_filters_match_nothing(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        Clip::factory()->create();

        $this->actingAs($operator)->get('/operator/clipers-combo?search=nepostojeci-igrac-xyz')
            ->assertOk()
            ->assertSee('Nema klipova za izabrane filtere');
    }

    public function test_operator_can_see_clip_details_in_modal(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create([
            'type' => ClipType::BigChance,
            'player_name' => 'Pedri',
            'source_video_url' => 'https://example.com/full-match.mp4',
        ]);

        $this->actingAs($operator)->get('/operator/clipers-combo')
            ->assertOk()
            ->assertSee('Pedri')
            ->assertSee('Velika šansa')
            ->assertSee('id="clip-'.$clip->id.'-modal"', false)
            ->assertSee('src="https://example.com/full-match.mp4"', false)
            ->assertSee('name="player_name" value="Pedri"', false)
            ->assertSee('data-thumbnail-video', false)
            ->assertSee('Thumbnail klipa')
            ->assertSee('name="decision" value="approve"', false)
            ->assertSee('name="decision" value="decline"', false)
            ->assertDontSee('Sačuvaj izmene')
            ->assertDontSee('Ponovljeni snimak')
            ->assertSee('Vreme događaja (UTC)<input type="datetime-local" disabled', false)
            ->assertDontSee('data-source-input', false)
            ->assertDontSee('data-load-source', false);
    }

    public function test_guest_cannot_open_clips_workspace(): void
    {
        $this->get('/operator/clipers-combo')->assertRedirect('/login');
    }

    public function test_old_clip_link_opens_modal_even_when_clip_is_not_on_first_page(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['occurred_at' => now()->subDays(2)]);
        Clip::factory()->count(9)->create(['occurred_at' => now()]);
        $workspaceUrl = route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $clip->id]);

        $this->actingAs($operator)->get(route('operator.clips.show', $clip))
            ->assertRedirect($workspaceUrl);

        $this->get($workspaceUrl)
            ->assertOk()
            ->assertSee('id="clip-'.$clip->id.'-modal"', false)
            ->assertSee('data-auto-open', false);
    }

    public function test_guest_is_redirected_from_old_clip_link(): void
    {
        $clip = Clip::factory()->create();

        $this->get(route('operator.clips.show', $clip))->assertRedirect('/login');
    }

    public function test_operator_can_approve_a_clip(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['status' => ClipStatus::Pending]);

        // No referer header: falls back to the clips grid.
        $this->actingAs($operator)->patch(route('operator.clips.approve', $clip))
            ->assertRedirect(route('operator.workspace', ['section' => 'clipers-combo']));

        $this->assertSame(ClipStatus::Approved, $clip->fresh()->status);
    }

    public function test_operator_can_decline_a_clip(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['status' => ClipStatus::Pending]);

        // No referer header: falls back to the clips grid.
        $this->actingAs($operator)->patch(route('operator.clips.decline', $clip))
            ->assertRedirect(route('operator.workspace', ['section' => 'clipers-combo']));

        $this->assertSame(ClipStatus::Declined, $clip->fresh()->status);
    }

    public function test_approving_a_clip_returns_to_the_page_it_was_submitted_from(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['status' => ClipStatus::Pending]);
        $clipsGridUrl = route('operator.workspace', ['section' => 'clipers-combo', 'type' => 'goal']);

        $this->actingAs($operator)
            ->from($clipsGridUrl)
            ->patch(route('operator.clips.approve', $clip))
            ->assertRedirect($clipsGridUrl);
    }

    public function test_guest_cannot_approve_a_clip(): void
    {
        $clip = Clip::factory()->create(['status' => ClipStatus::Pending]);

        $this->patch(route('operator.clips.approve', $clip))->assertRedirect('/login');

        $this->assertSame(ClipStatus::Pending, $clip->fresh()->status);
    }

    public function test_editing_archived_clip_metadata_keeps_its_saved_video_and_cut(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create([
            'video_path' => 'approved-clips/1/saved.mp4',
            'source_video_url' => 'https://video.example.test/live.m3u8',
            'cut_in_seconds' => 610,
            'cut_out_seconds' => 633,
            'duration_seconds' => 23,
        ]);

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve',
            'type' => ClipType::Goal->value,
            'team_name' => $event->home_team,
            'rating' => 5,
        ])->assertRedirect();

        $clip->refresh();
        $this->assertSame('approved-clips/1/saved.mp4', $clip->video_path);
        $this->assertSame(610, $clip->cut_in_seconds);
        $this->assertSame(633, $clip->cut_out_seconds);
        $this->assertSame(23, $clip->duration_seconds);
    }

    public function test_operator_can_edit_clip_details_and_cut_points(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/34' => Http::response(['data' => ['id' => 34, 'name' => 'Spain']]),
            '*/clubs/34/players*' => Http::response(['data' => [['display_name' => 'Pedri']], 'pagination' => ['count' => 1]]),
            '*' => Http::response(['data' => []]),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'home_club_api_id' => 34,
        ]);
        $clip = Clip::factory()->for($event)->create([
            'source_video_url' => 'https://example.com/full-match.mp4',
            'is_replay' => true,
        ]);
        $this->mock(ClipArchiveService::class, function ($mock): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()
                ->withArgs(fn ($event, $url, $start, $end) => $url === 'https://example.com/full-match.mp4' && $start === 42 && $end === 60)
                ->andReturn('approved-clips/1/123e4567-e89b-12d3-a456-426614174000.mp4');
        });
        $originalOccurredAt = $clip->occurred_at->toDateTimeString();

        $clipsGridUrl = route('operator.workspace', ['section' => 'clipers-combo']);

        $this->actingAs($operator)->from($clipsGridUrl)
            ->patch(route('operator.clips.update', $clip), [
                'decision' => 'approve',
                'type' => ClipType::Goal->value,
                'team_name' => 'Spain',
                'player_name' => 'Pedri',
                'minute' => 62,
                'home_score_at_clip' => 2,
                'away_score_at_clip' => 1,
                'rating' => 10,
                'duration_seconds' => 99,
                'occurred_at' => '2026-11-01T12:30',
                'is_replay' => 0,
                'source_video_url' => 'https://example.com/ignored.mp4',
                'cut_in_seconds' => 42,
                'cut_out_seconds' => 60,
            ])->assertRedirect($clipsGridUrl);

        $clip->refresh();
        $this->assertSame('Pedri', $clip->player_name);
        $this->assertSame('Spain', $clip->team_name);
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertTrue($clip->is_replay);
        $this->assertSame(10, $clip->rating);
        $this->assertSame(42, $clip->cut_in_seconds);
        $this->assertSame(60, $clip->cut_out_seconds);
        $this->assertSame(18, $clip->duration_seconds);
        $this->assertSame($originalOccurredAt, $clip->occurred_at->toDateTimeString());
        $this->assertSame('https://example.com/full-match.mp4', $clip->source_video_url);
        $this->assertSame("approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4", $clip->video_path);
    }

    public function test_declining_a_clip_saves_the_edited_fields_and_cut_points(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Pending,
            'source_video_url' => 'https://example.com/full-match.mp4',
            'team_name' => 'Spain',
            'player_name' => null,
        ]);

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'decline',
            'type' => ClipType::Goal->value,
            'team_name' => 'Spain',
            'player_name' => '',
            'rating' => 7,
            'occurred_at' => '2026-11-01T12:30',
            'is_replay' => 0,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
        ])->assertRedirect();

        $clip->refresh();
        $this->assertSame(ClipStatus::Declined, $clip->status);
        $this->assertSame(7, $clip->rating);
        $this->assertSame(10, $clip->cut_in_seconds);
        $this->assertSame(20, $clip->cut_out_seconds);
        $this->assertSame(10, $clip->duration_seconds);
    }

    public function test_clip_changes_require_an_approval_decision(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create(['status' => ClipStatus::Pending, 'team_name' => 'Spain', 'player_name' => null]);

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'type' => ClipType::Goal->value,
            'team_name' => 'Spain',
            'rating' => 8,
            'occurred_at' => '2026-11-01T12:30',
            'is_replay' => 0,
        ])->assertSessionHasErrors('decision');

        $this->assertSame(ClipStatus::Pending, $clip->fresh()->status);
    }

    public function test_player_options_only_include_the_selected_event_team(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/34' => Http::response(['data' => ['id' => 34, 'name' => 'Spain']]),
            '*/clubs/34/players*' => Http::response(['data' => [
                ['display_name' => 'Pedri'],
                ['display_name' => 'Rodri'],
            ], 'pagination' => ['count' => 2]]),
            '*/clubs/35' => Http::response(['data' => ['id' => 35, 'name' => 'Argentina']]),
            '*/clubs/35/players*' => Http::response(['data' => [['display_name' => 'Messi']], 'pagination' => ['count' => 1]]),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'home_club_api_id' => 34,
            'away_club_api_id' => 35,
        ]);
        $clip = Clip::factory()->for($event)->create();

        $this->actingAs($operator)->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'Spain']))
            ->assertOk()
            ->assertExactJson(['players' => ['Pedri', 'Rodri']]);

        $this->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'Argentina']))
            ->assertOk()
            ->assertExactJson(['players' => ['Messi']]);

        $this->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'France']))
            ->assertUnprocessable();
    }

    public function test_player_tags_are_loaded_from_api_and_saved_with_the_clip(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/34' => Http::response(['data' => ['id' => 34, 'name' => 'Spain']]),
            '*/clubs/34/players*' => Http::response(['data' => [['id' => 315, 'display_name' => 'Pedri']]]),
            '*/clubs/35' => Http::response(['data' => ['id' => 35, 'name' => 'Argentina']]),
            '*/clubs/35/players*' => Http::response(['data' => [['id' => 316, 'display_name' => 'Messi']]]),
            '*/players/315' => Http::response(['data' => [
                'id' => 315,
                'display_name' => 'Pedri',
                'nationality' => ['name' => 'Spain'],
                'date_of_birth' => '2002-11-25',
                'height_cm' => 174,
                'preferred_foot' => 'left',
            ]]),
            '*/competitions/2' => Http::response(['data' => ['id' => 2, 'name' => 'Premier League']]),
            '*/competitions/2/seasons*' => Http::response(['data' => [[
                'id' => 34,
                'name' => '2026/27',
                'start_date' => '2026-08-01',
                'end_date' => '2027-05-31',
            ]]]),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'competition' => 'Premier League',
            'competition_api_id' => 2,
            'home_team' => 'Spain',
            'home_club_api_id' => 34,
            'away_team' => 'Argentina',
            'away_club_api_id' => 35,
            'kickoff_at' => '2026-11-28 20:00:00',
        ]);
        $clip = Clip::factory()->for($event)->create(['team_name' => 'Spain', 'player_name' => null]);

        $this->actingAs($operator)->getJson(route('operator.clips.tags', [
            'clip' => $clip,
            'team' => 'Spain',
            'player' => 'Pedri',
        ]))->assertOk()
            ->assertJsonFragment(['key' => 'preferred_foot', 'label' => 'Dominantna noga', 'value' => 'Leva'])
            ->assertJsonFragment(['key' => 'season', 'label' => 'Sezona', 'value' => '2026/27'])
            ->assertJsonFragment(['key' => 'nationality', 'label' => 'Državljanstvo', 'value' => 'Spain']);

        $this->getJson(route('operator.clips.tags', [
            'clip' => $clip,
            'team' => 'Argentina',
            'player' => 'Pedri',
        ]))->assertUnprocessable();

        $this->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve',
            'type' => ClipType::Goal->value,
            'team_name' => 'Spain',
            'player_name' => 'Pedri',
            'rating' => 8,
            'is_replay' => 0,
        ])->assertRedirect();

        $clip->refresh();
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame('Leva', collect($clip->tags)->firstWhere('key', 'preferred_foot')['value']);
        $this->assertSame('2026/27', collect($clip->tags)->firstWhere('key', 'season')['value']);
    }

    public function test_clip_cannot_be_assigned_to_a_team_outside_its_event(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create();

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve',
            'type' => ClipType::Goal->value,
            'team_name' => 'France',
            'rating' => 4,
            'duration_seconds' => 18,
            'occurred_at' => '2026-11-01T12:30',
            'is_replay' => 0,
        ])->assertSessionHasErrors('team_name');

        $this->assertNull($clip->fresh()->team_name);
    }

    public function test_player_options_report_unavailable_roster(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/34' => Http::response(['data' => ['id' => 34, 'name' => 'Spain']]),
            '*/clubs/34/players*' => Http::response(['error' => ['code' => 'unavailable']], 500),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina', 'home_club_api_id' => 34]);
        $clip = Clip::factory()->for($event)->create();

        $this->actingAs($operator)->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'Spain']))
            ->assertStatus(503)
            ->assertJsonPath('message', 'Spisak igrača trenutno nije dostupan.');
    }

    public function test_player_options_require_operator_access(): void
    {
        $clip = Clip::factory()->create();
        $url = route('operator.clips.players', ['clip' => $clip, 'team' => $clip->event->home_team]);

        $this->getJson($url)->assertUnauthorized();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->getJson($url)->assertForbidden();
    }

    public function test_clip_cannot_be_assigned_to_a_player_outside_the_selected_team(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/34' => Http::response(['data' => ['id' => 34, 'name' => 'Spain']]),
            '*/clubs/34/players*' => Http::response(['data' => [['display_name' => 'Pedri']], 'pagination' => ['count' => 1]]),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'home_club_api_id' => 34,
        ]);
        $clip = Clip::factory()->for($event)->create();

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve',
            'type' => ClipType::Goal->value,
            'team_name' => 'Spain',
            'player_name' => 'Messi',
            'rating' => 4,
            'duration_seconds' => 18,
            'occurred_at' => '2026-11-01T12:30',
            'is_replay' => 0,
        ])->assertSessionHasErrors('player_name');

        $this->assertNull($clip->fresh()->team_name);
    }

    public function test_blank_team_is_rejected(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create(['team_name' => 'Spain', 'player_name' => 'Pedri']);

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve',
            'type' => ClipType::Goal->value,
            'team_name' => '',
            'player_name' => '',
            'rating' => 4,
            'duration_seconds' => 18,
            'occurred_at' => '2026-11-01T12:30',
            'is_replay' => 0,
        ])->assertSessionHasErrors('team_name');

        $this->assertSame('Spain', $clip->fresh()->team_name);
        $this->assertSame('Pedri', $clip->fresh()->player_name);
    }

    public function test_cut_end_must_follow_cut_start(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create();

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'approve',
            'type' => ClipType::Goal->value,
            'rating' => 4,
            'duration_seconds' => 18,
            'occurred_at' => '2026-11-01T12:30',
            'is_replay' => 0,
            'source_video_url' => 'https://example.com/full-match.mp4',
            'cut_in_seconds' => 60,
            'cut_out_seconds' => 42,
        ])->assertSessionHasErrors('cut_out_seconds');

        $this->assertNull($clip->fresh()->source_video_url);
    }

    public function test_invalid_edit_reopens_the_same_clip_modal(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create();

        $this->actingAs($operator)
            ->from(route('operator.workspace', ['section' => 'clipers-combo']))
            ->patch(route('operator.clips.update', $clip), [
                'decision' => 'approve',
                'clip_modal_id' => $clip->id,
                'type' => ClipType::Goal->value,
                'rating' => 11,
                'duration_seconds' => 18,
                'occurred_at' => '2026-11-01T12:30',
                'is_replay' => 0,
            ])->assertSessionHasErrors('rating');

        $this->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertSee('id="clip-'.$clip->id.'-modal"', false)
            ->assertSee('data-auto-open', false);
    }
}

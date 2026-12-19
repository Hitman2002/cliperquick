<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Exceptions\FinalHighlightStorageException;
use App\Jobs\SendMimirApprovedClip;
use App\Models\Clip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\FinalHighlightStorage;
use App\Services\MimirApprovalLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperatorClipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_trims_a_finished_clip_and_moves_its_pivot_into_the_new_cut(): void
    {
        Http::fake();
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'team_name' => $event->home_team,
            'duration_seconds' => 30,
        ]);
        $oldPath = "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4";
        $localPath = "approved-clips/{$event->id}/223e4567-e89b-12d3-a456-426614174000.mp4";
        $newPath = "final_highlights/events/event-{$event->id}/clip-{$clip->id}/final-0123456789abcdef.mp4";
        $clip->update(['video_path' => $oldPath]);

        $this->mock(ClipArchiveService::class, function ($mock) use ($clip, $oldPath, $localPath): void {
            $mock->shouldReceive('trimFinishedClip')->once()->withArgs(fn ($selected, $start, $end) => $selected->is($clip) && $start === 5.04 && $end === 20.08)->andReturn($localPath);
            $mock->shouldReceive('deleteArchivedMedia')->once()->with($localPath);
            $mock->shouldReceive('deleteArchivedMedia')->once()->with($oldPath);
        });
        $this->mock(FinalHighlightStorage::class, function ($mock) use ($clip, $localPath, $newPath): void {
            $mock->shouldReceive('publish')->once()->withArgs(fn ($selected, $path) => $selected->is($clip) && $path === $localPath)->andReturn($newPath);
        });

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->patchJson(route('operator.clips.metadata.update', $clip), [
                'type' => $clip->type->value,
                'team_name' => $event->home_team,
                'rating' => 8,
                'trim_in_seconds' => 5.04,
                'trim_out_seconds' => 20.08,
                'pivot_milliseconds' => 7000,
            ])->assertOk();

        $clip->refresh();
        $this->assertSame($newPath, $clip->video_path);
        $this->assertSame(16, $clip->duration_seconds);
        $this->assertSame(7000, $clip->pivot_milliseconds);
    }

    public function test_failed_storage_transfer_keeps_finished_clip_and_metadata_unchanged(): void
    {
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'team_name' => $event->home_team,
            'rating' => 5,
            'duration_seconds' => 26,
        ]);
        $originalPath = "final_highlights/events/event-{$event->id}/clip-{$clip->id}/final-0123456789abcdef.mp4";
        $temporaryPath = "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4";
        $clip->update(['video_path' => $originalPath]);
        $this->mock(ClipArchiveService::class, function ($mock) use ($clip, $temporaryPath): void {
            $mock->shouldReceive('trimFinishedClip')->once()->withArgs(fn ($selected, $start, $end) => $selected->is($clip) && $start === 0.0 && $end === 22.29)->andReturn($temporaryPath);
            $mock->shouldReceive('deleteArchivedMedia')->once()->with($temporaryPath);
        });
        $this->mock(FinalHighlightStorage::class, function ($mock): void {
            $mock->shouldReceive('publish')->once()->andThrow(new FinalHighlightStorageException('Storage Box trenutno nije dostupan. Pokušajte ponovo.'));
        });

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->patchJson(route('operator.clips.metadata.update', $clip), [
                'type' => ClipType::Goal->value,
                'team_name' => $event->home_team,
                'rating' => 8,
                'trim_in_seconds' => 0,
                'trim_out_seconds' => 22.29,
            ])->assertUnprocessable()->assertJsonValidationErrors('trim_out_seconds');

        $clip->refresh();
        $this->assertSame($originalPath, $clip->video_path);
        $this->assertSame(26, $clip->duration_seconds);
        $this->assertSame(5, $clip->rating);
        $this->assertSame(ClipStatus::Approved, $clip->status);
    }

    public function test_finished_clip_rejects_a_pivot_outside_the_trim_without_replacing_media(): void
    {
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'team_name' => $event->home_team,
            'duration_seconds' => 30,
            'video_path' => "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4",
        ]);

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->patchJson(route('operator.clips.metadata.update', $clip), [
                'type' => $clip->type->value,
                'team_name' => $event->home_team,
                'rating' => 8,
                'trim_in_seconds' => 5,
                'trim_out_seconds' => 10,
                'pivot_milliseconds' => 6000,
            ])->assertJsonValidationErrors('pivot_milliseconds');

        $this->assertSame(30, $clip->fresh()->duration_seconds);
    }

    public function test_operator_can_trim_a_finished_clip_from_its_dvr_when_no_final_file_exists(): void
    {
        Http::fake();
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'type' => ClipType::Goal,
            'team_name' => $event->home_team,
            'video_path' => null,
            'source_video_url' => 'https://video.example.test/match.mp4',
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 130,
            'duration_seconds' => 30,
        ]);
        $localPath = "approved-clips/{$event->id}/223e4567-e89b-12d3-a456-426614174000.mp4";
        $newPath = "final_highlights/events/event-{$event->id}/clip-{$clip->id}/final-0123456789abcdef.mp4";
        $this->mock(ClipArchiveService::class, function ($mock) use ($event, $localPath): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()->withArgs(fn ($selected, $url, $start, $end) => $selected->is($event) && $url === 'https://video.example.test/match.mp4' && $start === 105.04 && $end === 120.08)->andReturn($localPath);
            $mock->shouldReceive('deleteArchivedMedia')->once()->with($localPath);
        });
        $this->mock(FinalHighlightStorage::class, function ($mock) use ($localPath, $newPath): void {
            $mock->shouldReceive('publish')->once()->withArgs(fn ($selected, $path) => $path === $localPath)->andReturn($newPath);
        });

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->patchJson(route('operator.clips.metadata.update', $clip), [
                'type' => ClipType::Goal->value,
                'team_name' => $event->home_team,
                'rating' => 8,
                'trim_in_seconds' => 5.04,
                'trim_out_seconds' => 20.08,
            ])->assertOk();

        $clip->refresh();
        $this->assertSame($newPath, $clip->video_path);
        $this->assertSame(105, $clip->cut_in_seconds);
        $this->assertSame(121, $clip->cut_out_seconds);
        $this->assertSame(16, $clip->duration_seconds);
    }

    public function test_operator_updates_clip_metadata_without_changing_its_video_or_status(): void
    {
        Http::fake();
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'type' => ClipType::Goal,
            'team_name' => 'Spain',
            'player_name' => 'Old player',
            'rating' => 5,
            'video_path' => 'approved-clips/'.$event->id.'/123e4567-e89b-12d3-a456-426614174000.mp4',
        ]);

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->patchJson(route('operator.clips.metadata.update', $clip), [
                'type' => ClipType::BigChance->value,
                'team_name' => 'Argentina',
                'player_name' => 'New player',
                'rating' => 8,
            ])->assertOk();

        $clip->refresh();
        $this->assertSame(ClipType::BigChance, $clip->type);
        $this->assertSame('Argentina', $clip->team_name);
        $this->assertSame('New player', $clip->player_name);
        $this->assertSame(8, $clip->rating);
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame('approved-clips/'.$event->id.'/123e4567-e89b-12d3-a456-426614174000.mp4', $clip->video_path);
    }

    public function test_operator_deletes_clip_and_only_its_archived_media(): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create(['status' => ClipStatus::Approved]);
        $clipPath = "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4";
        $unrelatedPath = "approved-clips/{$event->id}/223e4567-e89b-12d3-a456-426614174000.mp4";
        Storage::disk('local')->put($clipPath, 'clip');
        Storage::disk('local')->put($unrelatedPath, 'another clip');
        $clip->update(['video_path' => $clipPath]);

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->deleteJson(route('operator.clips.destroy', $clip))
            ->assertOk();

        $this->assertDatabaseMissing('clips', ['id' => $clip->id]);
        Storage::disk('local')->assertMissing($clipPath);
        Storage::disk('local')->assertExists($unrelatedPath);
    }

    public function test_deleting_clip_preserves_media_referenced_by_another_clip(): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        $clipPath = "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4";
        Storage::disk('local')->put($clipPath, 'shared clip');
        $clip = Clip::factory()->for($event)->create(['video_path' => $clipPath]);
        Clip::factory()->for($event)->create(['context_video_path' => $clipPath]);

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->deleteJson(route('operator.clips.destroy', $clip))
            ->assertOk();

        $this->assertDatabaseMissing('clips', ['id' => $clip->id]);
        Storage::disk('local')->assertExists($clipPath);
    }

    public function test_clip_update_saves_pivot_and_rejects_one_beyond_duration(): void
    {
        Http::fake();
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create(['video_path' => 'final_highlights/events/event-1/clip-1/final.mp4', 'duration_seconds' => 10]);
        $operator = User::factory()->create(['role' => 'operator']);
        $data = [
            'decision' => 'decline',
            'type' => $clip->type->value,
            'team_name' => $event->home_team,
            'rating' => 5,
            'pivot_milliseconds' => 4500,
        ];

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), $data)->assertRedirect();
        $this->assertSame(4500, $clip->fresh()->pivot_milliseconds);

        $this->patch(route('operator.clips.update', $clip), [...$data, 'pivot_milliseconds' => 10001])
            ->assertSessionHasErrors('pivot_milliseconds');
        $this->assertSame(4500, $clip->fresh()->pivot_milliseconds);
    }

    public function test_approving_clip_logs_mimir_json_with_received_recording_id_and_milliseconds(): void
    {
        Http::fake();
        Queue::fake();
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
                    ->withArgs(fn ($event, $url, $start, $end) => $url === 'https://example.com/recording.mp4' && $start === 42.0 && $end === 60.0)
                    ->andReturnUsing(function () use ($archivedPath): string {
                        Storage::disk('local')->put($archivedPath, 'mp4 data');

                        return $archivedPath;
                    });
            });

            config(['services.mimir.api_key' => str_repeat('m', 64)]);
            $this->withToken(config('services.mimir.api_key'))->postJson('/api/mimir_stream', [
                'ID' => '48bbfa00-9472-4467-9f75-c0c9466eb2ae',
                'URL' => 'https://example.com/recording.mp4',
                'Segments' => [],
            ])->assertAccepted();

            $operator = User::factory()->create(['role' => 'operator']);
            $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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
            Queue::assertPushed(SendMimirApprovedClip::class, fn (SendMimirApprovedClip $job) => $job->clipId === $clip->id
                && $job->payload['id'] === '48bbfa00-9472-4467-9f75-c0c9466eb2ae'
                && $job->payload['start'] === 42000
                && $job->payload['end'] === 60000);
        } finally {
            Log::forgetChannel('send_mimir');
            @unlink($logFile);
        }
    }

    public function test_unrelated_null_url_mimir_recording_is_not_assigned_to_a_clip(): void
    {
        Queue::fake();
        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        $this->withToken(config('services.mimir.api_key'))->postJson('/api/mimir_stream', [
            'ID' => 'recording-without-url',
            'URL' => null,
            'Segments' => [],
        ])->assertAccepted();

        $clip = Clip::factory()->create([
            'status' => ClipStatus::Approved,
            'video_path' => 'approved-clips/1/test.mp4',
        ]);
        $this->assertNull(app(MimirApprovalLogger::class)->recordingIdFor($clip));
        app(MimirApprovalLogger::class)->record($clip);
        Queue::assertNotPushed(SendMimirApprovedClip::class);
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.approve', $clip))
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

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/clipers-combo')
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
            'minute' => null,
            'source_video_url' => $event->first_half_mp4_url,
            'cut_in_seconds' => 960,
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'team_name' => 'Crystal Palace',
            'player_name' => 'Mateta',
            'minute' => null,
            'source_video_url' => $event->second_half_mp4_url,
            'cut_in_seconds' => 120,
        ]);

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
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

        $response = $this->actingAsAssignedOperator($operator, $event)->get('/operator/clipers-combo?type=goal&team=Spain');

        $response->assertOk()
            ->assertSee('Pedri')
            ->assertDontSee('Musiala J.');
    }

    public function test_clips_page_shows_empty_state_when_filters_match_nothing(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create();

        $this->actingAsAssignedOperator($operator, $clip->event)->get('/operator/clipers-combo?search=nepostojeci-igrac-xyz')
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
            'tags' => [['key' => 'variant', 'label' => 'Verzija', 'value' => 'main']],
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/clipers-combo')
            ->assertOk()
            ->assertSee('Pedri')
            ->assertSee('Velika šansa')
            ->assertSee('id="clip-'.$clip->id.'-modal"', false)
            ->assertSee('src="https://example.com/full-match.mp4"', false)
            ->assertSee('name="player_name" value="Pedri"', false)
            ->assertSee('data-thumbnail-canvas', false)
            ->assertDontSee('data-thumbnail-video', false)
            ->assertSee('data-tag-group="match"', false)
            ->assertSee('data-tag-group="player"', false)
            ->assertSee('data-tag-group="clip"', false)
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

        $this->actingAsAssignedOperator($operator, $clip->event)->get(route('operator.clips.show', $clip))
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
        $this->actingAsAssignedOperator($operator, $clip->event)->patch(route('operator.clips.approve', $clip))
            ->assertRedirect(route('operator.workspace', ['section' => 'clipers-combo']));

        $this->assertSame(ClipStatus::Approved, $clip->fresh()->status);
    }

    public function test_operator_can_decline_a_clip(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['status' => ClipStatus::Pending]);

        // No referer header: falls back to the clips grid.
        $this->actingAsAssignedOperator($operator, $clip->event)->patch(route('operator.clips.decline', $clip))
            ->assertRedirect(route('operator.workspace', ['section' => 'clipers-combo']));

        $this->assertSame(ClipStatus::Declined, $clip->fresh()->status);
    }

    public function test_approving_a_clip_returns_to_the_page_it_was_submitted_from(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['status' => ClipStatus::Pending]);
        $clipsGridUrl = route('operator.workspace', ['section' => 'clipers-combo', 'type' => 'goal']);

        $this->actingAsAssignedOperator($operator, $clip->event)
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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
                ->withArgs(fn ($event, $url, $start, $end) => $url === 'https://example.com/full-match.mp4' && $start === 42.0 && $end === 60.0)
                ->andReturn('approved-clips/1/123e4567-e89b-12d3-a456-426614174000.mp4');
        });
        $originalOccurredAt = $clip->occurred_at->toDateTimeString();

        $clipsGridUrl = route('operator.workspace', ['section' => 'clipers-combo']);

        $this->actingAsAssignedOperator($operator, $event)->from($clipsGridUrl)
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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

        $this->actingAsAssignedOperator($operator, $event)->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'Spain']))
            ->assertOk()
            ->assertExactJson(['players' => ['Pedri', 'Rodri']]);

        $this->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'Argentina']))
            ->assertOk()
            ->assertExactJson(['players' => ['Messi']]);

        $this->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'France']))
            ->assertUnprocessable();
    }

    public function test_received_streamcut_team_and_player_remain_selected_through_review(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/34' => Http::response(['data' => ['id' => 34, 'name' => 'Paris Saint Germain']]),
            '*/clubs/34/players*' => Http::response(['data' => [['display_name' => 'PSG player']]]),
            '*/clubs/35' => Http::response(['data' => ['id' => 35, 'name' => 'Barcelona']]),
            '*/clubs/35/players*' => Http::response(['data' => [['display_name' => 'Barcelona player']]]),
            '*' => Http::response(['data' => []]),
        ]);

        $event = Event::factory()->create([
            'home_team' => 'Paris Saint Germain',
            'away_team' => 'Barcelona',
            'home_club_api_id' => 34,
            'away_club_api_id' => 35,
        ]);
        $jobId = '0123456789abcdef';
        DB::table('streamcut_jobs')->insert([
            'id' => $jobId, 'event_id' => $event->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([
            ['team' => 'FC Barcelona', 'side' => 'away', 'player' => 'PSG player'],
            ['team' => 'Paris Saint-Germain', 'side' => 'home', 'player' => 'PSG player'],
        ] as $index => $received) {
            $clip = Clip::factory()->for($event)->create([
                'status' => ClipStatus::Pending,
                'team_name' => $received['team'],
                'player_name' => $received['player'],
            ]);
            DB::table('streamcut_highlights')->insert([
                'event_id' => $event->id,
                'job_id' => $jobId,
                'highlight_key' => hash('sha256', $jobId.$index),
                'external_id' => 'received-'.$index,
                'group_id' => 'group-'.$index,
                'variant' => 'main',
                'seq' => 1,
                'state' => 'final',
                'payload' => json_encode(['moments' => [['team' => ['side' => $received['side'], 'name' => $received['team']]]]], JSON_THROW_ON_ERROR),
                'clip_id' => $clip->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $clips[$received['side']] = $clip;
        }

        $replay = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Pending,
            'team_name' => 'FC Barcelona',
            'player_name' => 'PSG player',
        ]);
        DB::table('streamcut_highlights')->insert([
            'event_id' => $event->id,
            'job_id' => $jobId,
            'highlight_key' => hash('sha256', $jobId.'replay'),
            'external_id' => 'received-replay',
            'group_id' => 'group-0',
            'variant' => 'replay',
            'seq' => 1,
            'state' => 'final',
            'payload' => json_encode(['moments' => []], JSON_THROW_ON_ERROR),
            'clip_id' => $replay->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']), $event)
            ->get(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $clips['away']->id]))
            ->assertOk()
            ->assertSee('value="FC Barcelona" selected', false)
            ->assertSee('value="PSG player" data-player-input', false);

        $this->getJson(route('operator.clips.players', ['clip' => $clips['away'], 'team' => 'FC Barcelona']))
            ->assertOk()->assertExactJson(['players' => ['Barcelona player']]);
        $this->getJson(route('operator.clips.players', ['clip' => $clips['home'], 'team' => 'Paris Saint-Germain']))
            ->assertOk()->assertExactJson(['players' => ['PSG player']]);
        $this->getJson(route('operator.clips.players', ['clip' => $replay, 'team' => 'FC Barcelona']))
            ->assertOk()->assertExactJson(['players' => ['Barcelona player']]);
        $this->getJson(route('operator.clips.tags', [
            'clip' => $clips['away'], 'team' => 'FC Barcelona', 'player' => 'PSG player',
        ]))->assertOk()->assertJsonFragment(['key' => 'team', 'label' => 'Tim', 'value' => 'FC Barcelona']);

        $this->patch(route('operator.clips.update', $clips['away']), [
            'decision' => 'approve',
            'type' => $clips['away']->type->value,
            'team_name' => 'FC Barcelona',
            'player_name' => 'PSG player',
            'rating' => 5,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('FC Barcelona', $clips['away']->fresh()->team_name);
        $this->assertSame('PSG player', $clips['away']->fresh()->player_name);
        $this->assertSame(ClipStatus::Approved, $clips['away']->fresh()->status);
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

        $this->actingAsAssignedOperator($operator, $event)->getJson(route('operator.clips.tags', [
            'clip' => $clip,
            'team' => 'Spain',
            'player' => 'Pedri',
        ]))->assertOk()
            ->assertJsonPath('groups.0.key', 'match')
            ->assertJsonPath('groups.1.key', 'player')
            ->assertJsonPath('groups.1.tags.0.value', 'Pedri')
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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

        $this->actingAsAssignedOperator($operator, $event)->getJson(route('operator.clips.players', ['clip' => $clip, 'team' => 'Spain']))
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.clips.update', $clip), [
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

        $this->actingAsAssignedOperator($operator, $clip->event)->patch(route('operator.clips.update', $clip), [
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

        $this->actingAsAssignedOperator($operator, $clip->event)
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

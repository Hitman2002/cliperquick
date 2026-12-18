<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperatorStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_storage_box_loads_twelve_events_at_a_time_from_saved_logo_urls(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $recentEvents = Event::factory()->count(12)->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'competition' => 'Matching league',
            'competition_logo_url' => 'https://images.example.test/league.png',
            'home_club_logo_url' => 'https://images.example.test/spain.png',
            'away_club_logo_url' => 'https://images.example.test/argentina.png',
            'kickoff_at' => '2026-11-10 12:00:00',
        ]);

        $recentEvents->each(fn (Event $event) => Clip::factory()->for($event)->create(['status' => ClipStatus::Approved]));

        $olderEvent = Event::factory()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'competition' => 'Older matching league',
            'kickoff_at' => '2026-11-01 12:00:00',
        ]);
        Clip::factory()->for($olderEvent)->create(['status' => ClipStatus::Approved]);

        $filteredUrl = '/operator/storage-box?from=2026-11-01&to=2026-11-30&team=Spain&sort=newest';

        $this->actingAsAssignedOperator($operator, $recentEvents->push($olderEvent))->get($filteredUrl, ['X-Storage-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Prikazano 12 od 13 događaja')
            ->assertSee('data-storage-load-more', false)
            ->assertSee('shown=24', false)
            ->assertSee('team=Spain', false)
            ->assertSee('src="https://images.example.test/league.png"', false)
            ->assertDontSee('Older matching league')
            ->assertDontSee('Filteri Storage Box')
            ->assertDontSee('id="operator-shell"', false);

        $this->get($filteredUrl.'&shown=24', ['X-Storage-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Older matching league')
            ->assertSee('Prikazano 13 od 13 događaja')
            ->assertDontSee('data-storage-load-more', false);

        Http::assertNothingSent();
    }

    public function test_remote_final_clip_has_a_playback_button_in_storage_box(): void
    {
        Http::fake();
        Storage::fake('public');
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create(['status' => ClipStatus::Approved]);
        $clip->update(['video_path' => "final_highlights/events/event-{$event->id}/clip-{$clip->id}/final-0123456789abcdef.mp4"]);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.storage.show', $event))
            ->assertOk()
            ->assertSee('Pusti klip')
            ->assertSee(route('operator.clips.video', $clip))
            ->assertDontSee('Video fajl nije dostupan');
    }

    public function test_approval_moves_a_clip_from_combo_to_its_event_in_storage_box(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Crystal Palace', 'away_team' => 'Newcastle United']);
        $clip = Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Pending,
            'player_name' => 'Joelinton',
            'team_name' => 'Newcastle United',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()->assertSee('Joelinton');
        $this->get(route('operator.workspace', ['section' => 'storage-box']))
            ->assertOk()->assertDontSee('Crystal Palace – Newcastle United');

        $this->patch(route('operator.clips.approve', $clip))->assertRedirect();

        $this->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()->assertDontSee('Joelinton');
        $this->get(route('operator.workspace', ['section' => 'storage-box']))
            ->assertOk()->assertSee('Crystal Palace – Newcastle United')->assertSee('1 klip');
        $this->get(route('operator.storage.show', $event))
            ->assertOk()->assertSee('Joelinton (NEW)');
    }

    public function test_storage_event_shows_only_approved_clips_and_playback_boundaries(): void
    {
        Http::fake();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://example.test/first.mp4']);
        Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'type' => ClipType::Goal,
            'player_name' => 'Approved Player',
            'source_video_url' => $event->first_half_mp4_url,
            'cut_in_seconds' => 22,
            'cut_out_seconds' => 38,
        ]);
        Clip::factory()->for($event)->create(['status' => ClipStatus::Pending, 'player_name' => 'Pending Player']);
        $replay = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'type' => ClipType::BigChance,
            'is_replay' => true,
            'player_name' => 'Replay Player',
            'video_path' => "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000/index.m3u8",
        ]);
        Storage::disk('local')->put($replay->video_path, '#EXTM3U');

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.storage.show', $event))
            ->assertOk()
            ->assertSee('Approved Player')
            ->assertSee('Replay Player')
            ->assertDontSee('Pending Player')
            ->assertSee('data-storage-video', false)
            ->assertSee('data-start="22" data-end="38"', false)
            ->assertSee('data-hls="1"', false)
            ->assertSee(route('operator.clips.video.hls', [$replay, 'index.m3u8']));
    }

    public function test_storage_box_requires_operator_login(): void
    {
        $event = Event::factory()->create();

        $this->get(route('operator.workspace', ['section' => 'storage-box']))->assertRedirect('/login');
        $this->get(route('operator.storage.show', $event))->assertRedirect('/login');
    }
}

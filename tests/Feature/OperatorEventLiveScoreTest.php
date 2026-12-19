<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorEventLiveScoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_header_and_score_endpoint_start_at_zero(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Paris Saint Germain',
            'away_team' => 'Barcelona',
        ]);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-event-live-score', false)
            ->assertSee('0:0');
        $this->get(route('operator.events.live-score', $event))
            ->assertOk()
            ->assertExactJson(['home' => 0, 'away' => 0]);
    }

    public function test_score_uses_goal_snapshots_and_ignores_replays_shorts_and_declined_goals(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Paris Saint Germain',
            'away_team' => 'Barcelona',
        ]);
        $operator->assignedEvents()->attach($event);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Approved,
            'is_replay' => false,
            'team_name' => $event->home_team,
            'home_score_at_clip' => null,
            'away_score_at_clip' => null,
            'occurred_at' => '2026-11-01 12:01:00',
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Pending,
            'is_replay' => false,
            'team_name' => $event->away_team,
            'home_score_at_clip' => 1,
            'away_score_at_clip' => 1,
            'occurred_at' => '2026-11-01 12:02:00',
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Pending,
            'is_replay' => false,
            'team_name' => $event->home_team,
            'home_score_at_clip' => 2,
            'away_score_at_clip' => 1,
            'occurred_at' => '2026-11-01 12:03:00',
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Pending,
            'is_replay' => true,
            'team_name' => $event->away_team,
            'home_score_at_clip' => 9,
            'away_score_at_clip' => 9,
            'occurred_at' => '2026-11-01 12:04:00',
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Declined,
            'is_replay' => false,
            'team_name' => $event->away_team,
            'home_score_at_clip' => 9,
            'away_score_at_clip' => 9,
            'occurred_at' => '2026-11-01 12:05:00',
        ]);
        $shortClip = Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Pending,
            'is_replay' => false,
            'team_name' => $event->away_team,
            'home_score_at_clip' => 9,
            'away_score_at_clip' => 9,
            'occurred_at' => '2026-11-01 12:06:00',
        ]);
        DB::table('streamcut_jobs')->insert([
            'id' => 'score-test',
            'event_id' => $event->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('streamcut_highlights')->insert([
            'event_id' => $event->id,
            'job_id' => 'score-test',
            'highlight_key' => hash('sha256', 'score-test-short'),
            'external_id' => 'score-test-short',
            'variant' => 'short',
            'seq' => 1,
            'state' => 'final',
            'clip_id' => $shortClip->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($operator)->get(route('operator.events.live-score', $event))
            ->assertOk()
            ->assertExactJson(['home' => 2, 'away' => 1]);
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('2:1');
    }

    public function test_declining_a_goal_removes_it_from_the_score(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Home', 'away_team' => 'Away']);
        $operator->assignedEvents()->attach($event);
        $goal = Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'status' => ClipStatus::Pending,
            'is_replay' => false,
            'team_name' => 'Home',
            'home_score_at_clip' => null,
            'away_score_at_clip' => null,
        ]);

        $this->actingAs($operator)->get(route('operator.events.live-score', $event))
            ->assertExactJson(['home' => 1, 'away' => 0]);
        $goal->update(['status' => ClipStatus::Declined]);
        $this->get(route('operator.events.live-score', $event))
            ->assertExactJson(['home' => 0, 'away' => 0]);
    }

    public function test_operator_cannot_read_another_events_live_score(): void
    {
        $event = Event::factory()->create();
        $operator = User::factory()->create([
            'role' => 'operator',
            'allowed_event_id' => Event::factory()->create()->id,
        ]);

        $this->get(route('operator.events.live-score', $event))->assertRedirect('/login');
        $this->actingAs($operator)->get(route('operator.events.live-score', $event))->assertNotFound();
    }
}

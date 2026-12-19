<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorClipRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_displays_a_new_clip_after_an_empty_list(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Trenutno nema klipova za obradu')
            ->assertDontSee('id="operator-shell"', false);

        $clip = Clip::factory()->create(['type' => ClipType::Goal, 'player_name' => 'New arrival']);
        $operator->assignedEvents()->attach($clip->event);

        $this->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('New arrival')
            ->assertSee('data-open-modal="clip-'.$clip->id.'-modal"', false)
            ->assertSee('data-clip-editor', false)
            ->assertDontSee('filter-search', false)
            ->assertDontSee('id="operator-shell"', false);
    }

    public function test_load_more_preserves_filters_and_shows_the_next_clips(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        $operator->assignedEvents()->attach($event);
        Clip::factory()->for($event)->count(12)->create([
            'type' => ClipType::Goal,
            'team_name' => 'Spain',
            'player_name' => 'Matching recent player',
            'rating' => 9,
            'occurred_at' => now(),
        ]);
        $olderClip = Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'team_name' => 'Spain',
            'player_name' => 'Matching older player',
            'rating' => 8,
            'occurred_at' => now()->subHour(),
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Card, 'team_name' => 'Spain', 'player_name' => 'Matching wrong type', 'rating' => 9,
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal, 'team_name' => 'Argentina', 'player_name' => 'Matching wrong team', 'rating' => 9,
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal, 'team_name' => 'Spain', 'player_name' => 'Matching low rating', 'rating' => 7,
        ]);
        Clip::factory()->for($event)->create([
            'type' => ClipType::Goal, 'team_name' => 'Spain', 'player_name' => 'Unrelated player', 'rating' => 9,
        ]);

        $this->actingAs($operator)
            ->get('/operator/clipers-combo?search=Matching&type=goal&team=Spain&rating=8', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Klipovi za obradu: 13')
            ->assertSee('Prikazano 12 od 13 klipova')
            ->assertSee('data-clips-load-more', false)
            ->assertSee('shown=24', false)
            ->assertSee('search=Matching', false)
            ->assertSee('team=Spain', false)
            ->assertDontSee('Matching older player');

        $this->get('/operator/clipers-combo?search=Matching&type=goal&team=Spain&rating=8&shown=24', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Prikazano 13 od 13 klipova')
            ->assertSee('data-open-modal="clip-'.$olderClip->id.'-modal"', false)
            ->assertSee('Matching recent player')
            ->assertDontSee('Matching wrong type')
            ->assertDontSee('Matching wrong team')
            ->assertDontSee('Matching low rating')
            ->assertDontSee('Unrelated player')
            ->assertDontSee('data-clips-load-more', false);
    }

    public function test_refresh_excludes_approved_and_declined_clips(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $pendingClip = Clip::factory()->create(['type' => ClipType::Goal, 'player_name' => 'Pending player']);
        $approvedClip = Clip::factory()->create(['type' => ClipType::Goal, 'status' => ClipStatus::Approved, 'player_name' => 'Approved player']);
        $declinedClip = Clip::factory()->create(['type' => ClipType::Goal, 'status' => ClipStatus::Declined, 'player_name' => 'Declined player']);
        $operator->assignedEvents()->attach([$pendingClip->event_id, $approvedClip->event_id, $declinedClip->event_id]);

        $this->actingAs($operator)->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Pending player')
            ->assertDontSee('Approved player')
            ->assertDontSee('Declined player');
    }

    public function test_finished_match_clips_are_kept_in_a_separate_tab_and_open_from_direct_links(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $activeEvent = Event::factory()->create();
        $finishedEvent = Event::factory()->finished()->create();
        $operator->assignedEvents()->attach([$activeEvent->id, $finishedEvent->id]);
        Clip::factory()->for($activeEvent)->create(['player_name' => 'Active player']);
        $finishedClip = Clip::factory()->for($finishedEvent)->create(['player_name' => 'Finished player']);

        $this->actingAs($operator)->get('/operator/clipers-combo')
            ->assertOk()
            ->assertSee('Active player')
            ->assertDontSee('Finished player')
            ->assertSee('Završeni mečevi');

        $this->get('/operator/clipers-combo?group=finished')
            ->assertOk()
            ->assertSee('Finished player')
            ->assertDontSee('Active player')
            ->assertSee('aria-current="page"', false);

        $this->get('/operator/clipers-combo?clip='.$finishedClip->id)
            ->assertOk()
            ->assertSee('Finished player')
            ->assertSee('data-open-modal="clip-'.$finishedClip->id.'-modal"', false);

        $this->assertSame(ClipStatus::Pending, $finishedClip->fresh()->status);
    }

    public function test_guest_refresh_redirects_to_login(): void
    {
        $this->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertRedirect('/login');
    }

    public function test_admin_can_refresh_operator_clips(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk();
    }

    public function test_refresh_header_on_other_sections_returns_the_full_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/operator/profile', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('id="operator-shell"', false)
            ->assertSee('Podaci o nalogu');
    }
}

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

        $this->actingAsAssignedOperator($operator)->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Još nema klipova')
            ->assertDontSee('id="operator-shell"', false);

        $clip = Clip::factory()->create(['type' => ClipType::Goal, 'player_name' => 'New arrival']);

        $this->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('New arrival')
            ->assertSee('data-open-modal="clip-'.$clip->id.'-modal"', false)
            ->assertSee('data-clip-editor', false)
            ->assertDontSee('filter-search', false)
            ->assertDontSee('id="operator-shell"', false);
    }

    public function test_refresh_preserves_all_filters_and_the_requested_page(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);
        Clip::factory()->for($event)->count(8)->create([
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

        $this->actingAsAssignedOperator($operator)
            ->get('/operator/clipers-combo?search=Matching&type=goal&team=Spain&rating=8&page=2', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Klipovi za obradu: 9')
            ->assertSee('data-open-modal="clip-'.$olderClip->id.'-modal"', false)
            ->assertDontSee('Matching recent player')
            ->assertDontSee('Matching wrong type')
            ->assertDontSee('Matching wrong team')
            ->assertDontSee('Matching low rating')
            ->assertDontSee('Unrelated player')
            ->assertSee('search=Matching', false)
            ->assertSee('team=Spain', false);
    }

    public function test_refresh_excludes_approved_and_declined_clips(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        Clip::factory()->create(['type' => ClipType::Goal, 'player_name' => 'Pending player']);
        Clip::factory()->create(['type' => ClipType::Goal, 'status' => ClipStatus::Approved, 'player_name' => 'Approved player']);
        Clip::factory()->create(['type' => ClipType::Goal, 'status' => ClipStatus::Declined, 'player_name' => 'Declined player']);

        $this->actingAsAssignedOperator($operator)->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Pending player')
            ->assertDontSee('Approved player')
            ->assertDontSee('Declined player');
    }

    public function test_guest_refresh_redirects_to_login(): void
    {
        $this->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertRedirect('/login');
    }

    public function test_admin_cannot_refresh_operator_clips(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/operator/clipers-combo', ['X-Clips-Refresh' => 'true'])
            ->assertForbidden();
    }

    public function test_refresh_header_on_other_sections_returns_the_full_page(): void
    {
        $this->actingAsAssignedOperator(User::factory()->create(['role' => 'operator']))
            ->get('/operator/profile', ['X-Clips-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('id="operator-shell"', false)
            ->assertSee('Podaci o nalogu');
    }
}

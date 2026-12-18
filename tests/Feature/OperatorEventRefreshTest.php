<?php

namespace Tests\Feature;

use App\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorEventRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_displays_a_new_event_after_an_empty_list(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/operator/events', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Još nema događaja')
            ->assertDontSee('id="operator-shell"', false);

        $event = Event::factory()->create(['competition' => 'New event league']);
        $operator->assignedEvents()->attach($event);

        $this->get('/operator/events', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('New event league')
            ->assertSee('data-open-modal="edit-event-'.$event->id.'-modal"', false)
            ->assertSee('data-event-edit-url="'.route('operator.events.edit', $event).'"', false)
            ->assertDontSee('id="edit-event-'.$event->id.'-modal"', false)
            ->assertDontSee('id="create-event-modal"', false)
            ->assertDontSee('id="filter-from"', false)
            ->assertDontSee('id="operator-shell"', false);
    }

    public function test_load_more_preserves_period_team_and_sorting(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $matchingEvents = Event::factory()->count(24)->create([
            'home_team' => 'Spain', 'competition' => 'Earlier matching league', 'kickoff_at' => '2026-11-02 12:00:00',
        ]);
        $event = Event::factory()->create([
            'home_team' => 'Spain', 'competition' => 'Target league', 'kickoff_at' => '2026-11-10 12:00:00',
        ]);
        $operator->assignedEvents()->attach($matchingEvents->push($event));
        Event::factory()->create([
            'home_team' => 'France', 'away_team' => 'Germany', 'competition' => 'Wrong team league', 'kickoff_at' => '2026-11-09 12:00:00',
        ]);
        Event::factory()->create([
            'home_team' => 'Spain', 'competition' => 'Before period league', 'kickoff_at' => '2026-10-31 12:00:00',
        ]);
        Event::factory()->create([
            'home_team' => 'Spain', 'competition' => 'After period league', 'kickoff_at' => '2026-12-01 12:00:00',
        ]);

        $filteredUrl = '/operator/events?from=2026-11-01&to=2026-11-30&team=Spain&sort=oldest';

        $this->actingAs($operator)
            ->get($filteredUrl, ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Prikazano 12 od 25 događaja')
            ->assertSee('Učitaj još')
            ->assertSee('shown=24', false)
            ->assertDontSee('Target league');

        $this->get($filteredUrl.'&shown=24', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Prikazano 24 od 25 događaja')
            ->assertSee('shown=36', false)
            ->assertDontSee('Target league');

        $this->get($filteredUrl.'&shown=36', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Target league')
            ->assertSee('data-open-modal="edit-event-'.$event->id.'-modal"', false)
            ->assertDontSee('id="edit-event-'.$event->id.'-modal"', false)
            ->assertSee('Earlier matching league')
            ->assertDontSee('Wrong team league')
            ->assertDontSee('Before period league')
            ->assertDontSee('After period league')
            ->assertSee('Prikazano 25 od 25 događaja')
            ->assertDontSee('Učitaj još');
    }

    public function test_refresh_detects_changed_event_data_even_when_its_timestamp_is_unchanged(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['competition' => 'Original league']);
        $operator->assignedEvents()->attach($event);
        $initialResponse = $this->actingAs($operator)->get('/operator/events', ['X-Events-Refresh' => 'true']);
        $initialResponse->assertOk()->assertSee('Original league');
        preg_match('/data-events-version="([^"]+)"/', $initialResponse->getContent(), $version);
        $event->timestamps = false;
        $event->update(['competition' => 'Updated league', 'status' => EventStatus::Finished]);

        $this->get('/operator/events', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Updated league')
            ->assertSee('data-event-status="finished"', false)
            ->assertDontSee('Original league')
            ->assertDontSee('data-events-version="'.$version[1].'"', false);
    }

    public function test_refresh_displays_the_filtered_empty_state(): void
    {
        Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/operator/events?team=Missing', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('Nema događaja za izabrane filtere');
    }

    public function test_guest_refresh_redirects_to_login(): void
    {
        $this->get('/operator/events', ['X-Events-Refresh' => 'true'])->assertRedirect('/login');
    }

    public function test_admin_can_refresh_event_list(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/operator/events', ['X-Events-Refresh' => 'true'])
            ->assertOk();
    }

    public function test_refresh_header_on_other_sections_returns_the_full_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/operator/profile', ['X-Events-Refresh' => 'true'])
            ->assertOk()
            ->assertSee('id="operator-shell"', false)
            ->assertSee('Podaci o nalogu');
    }
}

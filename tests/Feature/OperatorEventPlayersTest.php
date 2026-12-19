<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorEventPlayersTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_suggestions_follow_the_selected_event_team(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/clubs/9011/players*' => Http::response(['data' => [['display_name' => 'Eze'], ['display_name' => 'Mateta']]]),
            '*/clubs/9012/players*' => Http::response(['data' => [['display_name' => 'Isak']]]),
            '*/clubs/9011' => Http::response(['data' => ['id' => 9011, 'name' => 'Crystal Palace']]),
            '*/clubs/9012' => Http::response(['data' => ['id' => 9012, 'name' => 'Newcastle United']]),
            '*' => Http::response(['data' => []]),
        ]);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Crystal Palace',
            'home_club_api_id' => 9011,
            'away_team' => 'Newcastle United',
            'away_club_api_id' => 9012,
            'first_half_mp4_url' => 'https://video.example.test/first.mp4',
        ]);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->getJson(route('operator.events.players', ['event' => $event, 'team' => 'Crystal Palace']))
            ->assertOk()->assertExactJson(['players' => ['Eze', 'Mateta']]);
        $this->getJson(route('operator.events.players', ['event' => $event, 'team' => 'Newcastle United']))
            ->assertOk()->assertExactJson(['players' => ['Isak']]);
        $this->getJson(route('operator.events.players', ['event' => $event, 'team' => 'Other']))
            ->assertUnprocessable();

        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-players-url="'.route('operator.events.players', $event).'"', false);
    }

    public function test_guest_cannot_get_event_player_suggestions(): void
    {
        $event = Event::factory()->create();

        $this->getJson(route('operator.events.players', ['event' => $event, 'team' => $event->home_team]))
            ->assertUnauthorized();
    }
}

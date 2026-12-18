<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Sport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BasketballClipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_basketball_without_football_api_records(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            ...$this->eventData(),
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $event = Event::query()->sole();
        $this->assertSame(Sport::Basketball, $event->sport);
        $this->assertSame('EuroLeague', $event->competition);
        $this->assertSame('Partizan', $event->home_team);
        $this->assertSame('Crvena zvezda', $event->away_team);
        $this->assertNull($event->competition_api_id);
        $this->assertNull($event->home_club_api_id);
        $this->assertNull($event->away_club_api_id);
        $this->get(route('operator.events.show', $event))->assertOk()
            ->assertSee('<option value="point"', false)
            ->assertSee('<option value="block"', false)
            ->assertDontSee('<option value="goal"', false)
            ->assertDontSee('<option value="score_change"', false)
            ->assertDontSee('<option value="penalty"', false);
    }

    public function test_basketball_clip_title_uses_sportsdata_club_abbreviation(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/search*' => Http::response(['data' => [
                ['type' => 'club', 'id' => 946, 'display_name' => 'Crvena zvezda'],
            ]]),
            '*/clubs/946' => Http::response(['data' => [
                'id' => 946, 'sport_id' => 2, 'name' => 'KK Crvena zvezda Belgrade',
                'short_name' => 'Crvena zvezda', 'abbreviation' => 'CZV',
            ]]),
        ]);
        $operator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($operator)->post(route('operator.events.store'), $this->eventData())
            ->assertSessionHasNoErrors()->assertRedirect();

        $event = Event::query()->sole();
        $this->assertSame('CZV', $event->away_club_abbreviation);
        $clip = Clip::factory()->for($event)->create([
            'team_name' => 'Crvena zvezda',
            'player_name' => 'Baldwin Jr. P.',
            'minute' => 12,
        ]);
        $this->assertSame("Baldwin Jr. P. (CZV) 12'", $clip->highlightTitle());
    }

    public function test_existing_basketball_event_can_receive_club_abbreviation(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/search*' => Http::response(['data' => [
                ['type' => 'club', 'id' => 946, 'display_name' => 'Crvena zvezda'],
            ]]),
            '*/clubs/946' => Http::response(['data' => [
                'id' => 946, 'sport_id' => 2, 'name' => 'KK Crvena zvezda Belgrade',
                'short_name' => 'Crvena zvezda', 'abbreviation' => 'CZV',
            ]]),
        ]);
        $event = Event::factory()->create([
            'sport' => Sport::Basketball,
            'home_team' => 'Partizan',
            'away_team' => 'Crvena zvezda',
        ]);

        $this->artisan('events:backfill-club-abbreviations', ['--event' => $event->id, '--dry-run' => true])
            ->assertSuccessful();
        $this->assertNull($event->fresh()->away_club_abbreviation);

        $this->artisan('events:backfill-club-abbreviations', ['--event' => $event->id])
            ->assertSuccessful();
        $this->assertSame('CZV', $event->fresh()->away_club_abbreviation);
    }

    #[TestWith(['competition_name'])]
    #[TestWith(['home_team_name'])]
    #[TestWith(['away_team_name'])]
    public function test_basketball_requires_league_and_team_names(string $field): void
    {
        $operator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            ...$this->eventData(),
            $field => '',
        ])->assertSessionHasErrors($field);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_basketball_rejects_the_same_home_and_away_team(): void
    {
        $operator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            ...$this->eventData(),
            'away_team_name' => 'PARTIZAN',
        ])->assertSessionHasErrors(['away_team_name' => 'Domaćin i gost moraju biti različiti timovi.']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_unknown_sport_is_rejected(): void
    {
        $operator = User::factory()->create(['role' => 'admin']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            ...$this->eventData(),
            'sport' => 'unknown',
        ])->assertSessionHasErrors('sport');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_operator_can_edit_basketball_names_without_football_api_requests(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['sport' => Sport::Basketball]);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->patch(route('operator.events.update', $event), $this->eventData())
            ->assertSessionHasNoErrors()->assertRedirect(route('operator.events.show', $event));

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'sport' => 'basketball',
            'competition' => 'EuroLeague',
            'home_team' => 'Partizan',
            'away_team' => 'Crvena zvezda',
        ]);
    }

    public function test_an_event_cannot_change_sport_after_creation(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->patch(route('operator.events.update', $event), $this->eventData())
            ->assertSessionHasErrors('sport');

        $this->assertSame(Sport::Football, $event->fresh()->sport);
    }

    #[TestWith(['point', 'Poen'])]
    #[TestWith(['three_pointer', 'Trojka'])]
    #[TestWith(['free_throw', 'Slobodno bacanje'])]
    #[TestWith(['foul', 'Faul'])]
    #[TestWith(['assist', 'Asistencija'])]
    #[TestWith(['rebound', 'Skok'])]
    #[TestWith(['block', 'Blokada'])]
    public function test_operator_can_save_and_display_each_basketball_type(string $type, string $label): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['sport' => Sport::Basketball, 'stream_url' => 'https://video.example.test/live.m3u8']);
        $operator->assignedEvents()->attach($event);
        $this->mock(ClipArchiveService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('archive')->once()->andReturn('approved-clips/test.mp4');
        });

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            ...$this->clipData($event),
            'type' => $type,
        ])->assertSessionHasNoErrors()->assertRedirect(route('operator.events.show', $event));

        $clip = $event->clips()->sole();
        $this->assertSame($type, $clip->type->value);
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame(10, $clip->duration_seconds);
        $this->get(route('operator.events.show', $event))->assertOk()->assertSee($label);
        Http::assertNothingSent();
    }

    #[TestWith(['basketball', 'goal'])]
    #[TestWith(['football', 'point'])]
    public function test_manual_clips_reject_types_from_another_sport(string $sport, string $type): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['sport' => $sport, 'stream_url' => 'https://video.example.test/live.m3u8']);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->post(route('operator.events.clips.store', $event), [
            ...$this->clipData($event),
            'type' => $type,
        ])->assertSessionHasErrors('type');

        $this->assertDatabaseCount('clips', 0);
    }

    public function test_basketball_clip_review_accepts_basketball_types_and_scores_over_99(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['sport' => Sport::Basketball]);
        $operator->assignedEvents()->attach($event);
        $clip = Clip::factory()->for($event)->create(['type' => ClipType::Point, 'player_name' => null]);

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'decline',
            'type' => 'three_pointer',
            'team_name' => $event->home_team,
            'rating' => 8,
            'home_score_at_clip' => 105,
            'away_score_at_clip' => 102,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('clips', [
            'id' => $clip->id,
            'type' => 'three_pointer',
            'status' => 'declined',
            'home_score_at_clip' => 105,
            'away_score_at_clip' => 102,
        ]);
        Http::assertNothingSent();
    }

    #[TestWith(['basketball', 'goal', 'point'])]
    #[TestWith(['football', 'point', 'goal'])]
    public function test_clip_review_rejects_types_from_another_sport(string $sport, string $invalidType, string $originalType): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['sport' => $sport]);
        $operator->assignedEvents()->attach($event);
        $clip = Clip::factory()->for($event)->create(['type' => $originalType, 'player_name' => null]);

        $this->actingAs($operator)->patch(route('operator.clips.update', $clip), [
            'decision' => 'decline',
            'type' => $invalidType,
            'team_name' => $event->home_team,
            'rating' => 8,
        ])->assertSessionHasErrors('type');

        $this->assertSame($originalType, $clip->fresh()->type->value);
        $this->assertSame(ClipStatus::Pending, $clip->fresh()->status);
    }

    /**
     * @return array<string, string>
     */
    private function eventData(): array
    {
        return [
            'sport' => 'basketball',
            'event_date' => '2026-11-12',
            'event_time' => '20:30',
            'competition_name' => 'EuroLeague',
            'home_team_name' => 'Partizan',
            'away_team_name' => 'Crvena zvezda',
            'first_half_mp4_url' => 'https://video.example.test/basketball.mp4',
        ];
    }

    /**
     * @return array{team_name: string, cut_in_seconds: int, cut_out_seconds: int, occurred_at: string}
     */
    private function clipData(Event $event): array
    {
        return [
            'team_name' => $event->home_team,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
            'occurred_at' => '2026-11-12T20:31:00Z',
        ];
    }
}

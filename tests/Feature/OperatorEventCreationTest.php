<?php

namespace Tests\Feature;

use App\EventStatus;
use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorEventCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_event_from_api_choices_and_an_operator_hls_stream(): void
    {
        $this->travelTo('2026-10-31 12:00:00');
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/competitions/2' => Http::response(['data' => ['id' => 2, 'name' => 'Premier League', 'logo_url' => 'https://example.com/league.png']]),
            '*/clubs/101' => Http::response(['data' => ['id' => 101, 'name' => 'Ipswich Town', 'display_name' => 'Ipswich', 'abbreviation' => 'IPS', 'logo_url' => 'https://example.com/home.png']]),
            '*/clubs/102' => Http::response(['data' => ['id' => 102, 'name' => 'Liverpool', 'display_name' => 'LIV', 'abbreviation' => 'LFC', 'logo_url' => 'https://example.com/away.png']]),
        ]);
        $operator = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $stream = Stream::query()->create([
            'user_id' => $operator->id,
            'name' => 'Prenos utakmice',
            'protocol' => 'hls',
            'url' => 'https://video.example.test/live/index.m3u8',
        ]);

        $this->actingAs($admin)->post(route('operator.events.store'), [
            'event_date' => '2026-11-01',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'stream_id' => $stream->id,
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ])->assertRedirect()
            ->assertSessionHas('status', 'Event je kreiran.');

        $event = Event::query()->sole();
        $this->assertSame('Premier League', $event->competition);
        $this->assertSame('Ipswich Town', $event->home_team);
        $this->assertSame('Liverpool', $event->away_team);
        $this->assertSame('IPS', $event->home_club_abbreviation);
        $this->assertSame('LFC', $event->away_club_abbreviation);
        $this->assertSame('https://example.com/league.png', $event->competition_logo_url);
        $this->assertSame('https://example.com/home.png', $event->home_club_logo_url);
        $this->assertSame('https://example.com/away.png', $event->away_club_logo_url);
        $this->assertSame('2026-11-01 20:30:00', $event->kickoff_at->format('Y-m-d H:i:s'));
        $this->assertSame(EventStatus::Scheduled, $event->status);
        $this->assertSame($stream->id, $event->stream_id);
        $this->assertSame($stream->url, $event->stream_url);
        $this->assertSame('ips-liv-2', $event->streamcut_source_path);
        $this->assertSame('sr:sport_event:72221244', $event->streamcut_sport_event_id);

        $operator->assignedEvents()->attach($event);
        $this->actingAs($operator);
        Http::fake();
        $this->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertSee('01.11.2026. 20:30 UTC');
    }

    public function test_search_returns_typed_api_suggestions_with_country_context(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake(['*/search*' => Http::response(['data' => [
            ['type' => 'competition', 'id' => 2, 'display_name' => 'Premier League', 'context' => ['name' => 'England']],
            ['type' => 'competition', 'id' => 18, 'display_name' => 'Premier League', 'context' => ['name' => 'Russia']],
            ['type' => 'club', 'id' => 26, 'display_name' => 'Liverpool'],
        ]])]);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->getJson(route('operator.sports.search', ['type' => 'competition', 'q' => 'Prem']))
            ->assertOk()
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.context', 'England')
            ->assertJsonPath('results.1.id', 18);
    }

    public function test_club_search_returns_the_club_name_instead_of_the_short_display_name(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/search*' => Http::response(['data' => [
                ['type' => 'club', 'id' => 101, 'display_name' => 'Ipswich', 'context' => ['name' => 'England']],
            ]]),
            '*/clubs/101' => Http::response(['data' => ['id' => 101, 'name' => 'Ipswich Town', 'short_name' => 'Ipswich']]),
        ]);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->getJson(route('operator.sports.search', ['type' => 'club', 'q' => 'Ips']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.name', 'Ipswich Town')
            ->assertJsonPath('results.0.context', 'England');
    }

    public function test_admin_can_select_an_operator_srt_stream_without_a_browser_playable_hls_stream(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/competitions/2' => Http::response(['data' => ['id' => 2, 'name' => 'Premier League']]),
            '*/clubs/101' => Http::response(['data' => ['id' => 101, 'name' => 'Ipswich Town']]),
            '*/clubs/102' => Http::response(['data' => ['id' => 102, 'name' => 'Liverpool']]),
        ]);
        $operator = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $srt = Stream::query()->create([
            'user_id' => $operator->id,
            'name' => 'Test1 - srt',
            'protocol' => 'srt',
            'url' => 'srt://136.243.38.221:8890?streamid=publish:ips-liv-2',
        ]);

        $this->actingAs($admin)->get(route('admin.events.create'))
            ->assertOk()
            ->assertSee('SRT stream za prenos')
            ->assertSee('data-srt-path="ips-liv-2"', false)
            ->assertSee('Test1 - srt');

        $this->actingAs($admin)->post(route('operator.events.store'), [
            'event_date' => '2026-11-01',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'streamcut_stream_id' => $srt->id,
        ])->assertRedirect();

        $event = Event::query()->sole();
        $this->assertSame($srt->id, $event->streamcut_stream_id);
        $this->assertSame('ips-liv-2', $event->streamcut_source_path);
        $this->assertNull($event->streamcut_sport_event_id);
        $this->assertSame('http://127.0.0.1:8000/live-preview/ips-liv-2/index.m3u8', $event->stream_url);
        $operator->assignedEvents()->attach($event);
        $this->actingAs($operator);
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-manual-clip-form', false)
            ->assertSee('Ručni rez je moguć uz aktivan video.')
            ->assertSee('data-hls-url="http://127.0.0.1:8000/live-preview/ips-liv-2/index.m3u8"', false);
    }

    public function test_operator_cannot_create_an_event_even_with_another_operators_stream(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $owner = User::factory()->create(['role' => 'operator']);
        $stream = Stream::query()->create(['user_id' => $owner->id, 'name' => 'Tuđi prenos', 'protocol' => 'hls', 'url' => 'https://video.example.test/live.m3u8']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            'event_date' => '2026-11-01',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'stream_id' => $stream->id,
        ])->assertNotFound();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_event_rejects_same_team_and_non_hls_stream(): void
    {
        $operator = User::factory()->create(['role' => 'admin']);
        $stream = Stream::query()->create(['user_id' => $operator->id, 'name' => 'RTSP izvor', 'protocol' => 'rtsp', 'url' => 'rtsp://video.example.test/live']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            'event_date' => '2026-11-01',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 101,
            'stream_id' => $stream->id,
        ])->assertSessionHasErrors(['home_club_api_id', 'stream_id']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_event_is_not_created_when_selected_api_record_is_missing(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake(['*' => Http::response(['data' => null])]);
        $operator = User::factory()->create(['role' => 'admin']);
        $stream = Stream::query()->create(['user_id' => $operator->id, 'name' => 'HLS izvor', 'protocol' => 'hls', 'url' => 'https://video.example.test/live.m3u8']);

        $this->actingAs($operator)->post(route('operator.events.store'), [
            'event_date' => '2026-11-01',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'stream_id' => $stream->id,
        ])->assertSessionHasErrors(['competition_api_id', 'home_club_api_id', 'away_club_api_id']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_admin_can_create_an_event_with_a_direct_hls_url_and_fine_cut_settings(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/competitions/2' => Http::response(['data' => ['id' => 2, 'name' => 'Premier League']]),
            '*/clubs/101' => Http::response(['data' => ['id' => 101, 'name' => 'Ipswich Town']]),
            '*/clubs/102' => Http::response(['data' => ['id' => 102, 'name' => 'Liverpool']]),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('operator.events.store'), [
            'event_date' => '2026-11-01',
            'event_time' => '20:30',
            'competition_api_id' => 2,
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'stream_url' => 'https://video.example.test/live.m3u8',
            'fine_cut_before_seconds' => 25,
            'fine_cut_after_seconds' => 35,
        ])->assertRedirect()->assertSessionHas('status', 'Event je kreiran.');

        $event = Event::query()->sole();
        $this->assertSame('https://video.example.test/live.m3u8', $event->stream_url);
        $this->assertNull($event->stream_id);
        $this->assertSame(25, $event->fine_cut_before_seconds);
        $this->assertSame(35, $event->fine_cut_after_seconds);
        $this->get(route('operator.events.edit', $event))->assertOk()->assertSee('Streamcut Callback URL');
    }
}

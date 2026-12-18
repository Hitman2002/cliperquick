<?php

namespace Tests\Feature;

use App\EventStatus;
use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorEventUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_change_start_time_without_reselecting_legacy_event_details(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'competition' => 'Premier League',
            'home_team' => 'Ipswich Town',
            'away_team' => 'Liverpool',
            'stream_url' => 'https://video.example.test/old.m3u8',
            'status' => EventStatus::Live,
            'kickoff_at' => '2026-11-01 09:20:00',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-01',
            'event_time' => '12:30',
            'competition_name' => 'Premier League',
            'home_team_name' => 'Ipswich Town',
            'away_team_name' => 'Liverpool',
            'stream_id' => '',
        ])->assertRedirect(route('operator.events.show', $event))
            ->assertSessionHas('status', 'Event je izmenjen.');

        $event->refresh();
        $this->assertSame('2026-11-01 12:30:00', $event->kickoff_at->format('Y-m-d H:i:s'));
        $this->assertSame('Premier League', $event->competition);
        $this->assertSame('Ipswich Town', $event->home_team);
        $this->assertSame('Liverpool', $event->away_team);
        $this->assertSame('https://video.example.test/old.m3u8', $event->stream_url);
        $this->assertSame(EventStatus::Live, $event->status);
        Http::assertNothingSent();
    }

    public function test_operator_can_change_api_choices_and_stream(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::fake([
            '*/competitions/2' => Http::response(['data' => ['id' => 2, 'name' => 'Premier League', 'logo_url' => 'https://example.com/new-league.png']]),
            '*/clubs/101' => Http::response(['data' => ['id' => 101, 'name' => 'Ipswich Town', 'display_name' => 'Ipswich', 'logo_url' => 'https://example.com/new-home.png']]),
            '*/clubs/102' => Http::response(['data' => ['id' => 102, 'name' => 'Liverpool', 'display_name' => 'LIV', 'logo_url' => 'https://example.com/new-away.png']]),
        ]);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['competition' => 'Old League', 'home_team' => 'Old Home', 'away_team' => 'Old Away']);
        $stream = Stream::query()->create(['user_id' => $operator->id, 'name' => 'New HLS', 'protocol' => 'hls', 'url' => 'https://video.example.test/new.m3u8']);

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-02',
            'event_time' => '20:30',
            'competition_name' => 'Premier League',
            'competition_api_id' => 2,
            'home_team_name' => 'Ipswich Town',
            'home_club_api_id' => 101,
            'away_team_name' => 'Liverpool',
            'away_club_api_id' => 102,
            'stream_id' => $stream->id,
        ])->assertRedirect(route('operator.events.show', $event));

        $event->refresh();
        $this->assertSame('Premier League', $event->competition);
        $this->assertSame(2, $event->competition_api_id);
        $this->assertSame('Ipswich Town', $event->home_team);
        $this->assertSame('Liverpool', $event->away_team);
        $this->assertSame('https://example.com/new-league.png', $event->competition_logo_url);
        $this->assertSame('https://example.com/new-home.png', $event->home_club_logo_url);
        $this->assertSame('https://example.com/new-away.png', $event->away_club_logo_url);
        $this->assertSame($stream->id, $event->stream_id);
        $this->assertSame($stream->url, $event->stream_url);
    }

    public function test_typed_team_name_without_an_api_selection_is_rejected(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Spain', 'away_team' => 'Argentina']);

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-02',
            'event_time' => '20:30',
            'competition_name' => $event->competition,
            'home_team_name' => 'Unverified Club',
            'away_team_name' => 'Argentina',
        ])->assertSessionHasErrors(['home_club_api_id']);

        $this->assertSame('Spain', $event->fresh()->home_team);
    }

    public function test_operator_can_attach_srt_for_streamcut_and_keep_the_existing_hls_preview(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/preview.m3u8']);
        $srt = Stream::query()->create([
            'user_id' => $operator->id,
            'name' => 'SRT izvor',
            'protocol' => 'srt',
            'url' => 'srt://136.243.38.221:8890?streamid=publish:ips-liv-2',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-02',
            'event_time' => '20:30',
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'streamcut_stream_id' => $srt->id,
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ])->assertRedirect(route('operator.events.show', $event));

        $event->refresh();
        $this->assertSame($srt->id, $event->streamcut_stream_id);
        $this->assertSame('ips-liv-2', $event->streamcut_source_path);
        $this->assertSame('https://video.example.test/preview.m3u8', $event->stream_url);
    }

    public function test_operator_cannot_assign_another_operators_stream_while_editing(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $owner = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $stream = Stream::query()->create(['user_id' => $owner->id, 'name' => 'Private HLS', 'protocol' => 'hls', 'url' => 'https://video.example.test/private.m3u8']);

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.events.update', $event), [
            'event_date' => '2026-11-02',
            'event_time' => '20:30',
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'stream_id' => $stream->id,
        ])->assertSessionHasErrors(['stream_id']);

        $this->assertNull($event->fresh()->stream_id);
    }

    public function test_edit_dialog_is_available_on_events_page_and_event_detail(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['kickoff_at' => '2026-11-01 09:20:00']);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertSee('edit-event-'.$event->id.'-modal')
            ->assertSee('Uredi');
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Uredi event')
            ->assertSee('value="2026-11-01"', false)
            ->assertSee('value="09:20"', false);
    }

    public function test_admin_can_edit_the_direct_hls_url_and_fine_cut_settings_from_events(): void
    {
        Http::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/old.m3u8']);

        $this->actingAs($admin)->get(route('operator.events.edit', $event))
            ->assertOk()
            ->assertSee('value="https://video.example.test/old.m3u8"', false)
            ->assertSee('Materijal za fini rez')
            ->assertSee('Streamcut Callback URL');

        $this->patch(route('operator.events.update', $event), [
            'event_date' => $event->kickoff_at->copy()->utc()->format('Y-m-d'),
            'event_time' => $event->kickoff_at->copy()->utc()->format('H:i'),
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'stream_url' => 'https://video.example.test/new.m3u8',
            'fine_cut_before_seconds' => 15,
            'fine_cut_after_seconds' => 45,
        ])->assertRedirect(route('operator.events.show', $event));

        $event->refresh();
        $this->assertSame('https://video.example.test/new.m3u8', $event->stream_url);
        $this->assertSame(15, $event->fine_cut_before_seconds);
        $this->assertSame(45, $event->fine_cut_after_seconds);

        $streamOwner = User::factory()->create(['role' => 'operator']);
        $sharedStream = Stream::query()->create([
            'user_id' => $streamOwner->id,
            'name' => 'Zajednički HLS',
            'protocol' => 'hls',
            'url' => 'https://video.example.test/shared.m3u8',
        ]);

        $this->actingAs($admin)->patch(route('operator.events.update', $event), [
            'event_date' => $event->kickoff_at->copy()->utc()->format('Y-m-d'),
            'event_time' => $event->kickoff_at->copy()->utc()->format('H:i'),
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'stream_id' => $sharedStream->id,
            'stream_url' => $event->stream_url,
        ])->assertRedirect(route('operator.events.show', $event));

        $this->assertSame($sharedStream->id, $event->fresh()->stream_id);
        $this->assertSame($sharedStream->url, $event->fresh()->stream_url);
    }

    public function test_operator_cannot_change_admin_event_settings(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/old.m3u8',
            'fine_cut_before_seconds' => 20,
        ]);

        $this->actingAsAssignedOperator($operator, $event)->patch(route('operator.events.update', $event), [
            'event_date' => $event->kickoff_at->copy()->utc()->format('Y-m-d'),
            'event_time' => $event->kickoff_at->copy()->utc()->format('H:i'),
            'competition_name' => $event->competition,
            'home_team_name' => $event->home_team,
            'away_team_name' => $event->away_team,
            'stream_url' => 'https://video.example.test/unapproved.m3u8',
            'fine_cut_before_seconds' => 100,
        ])->assertRedirect(route('operator.events.show', $event));

        $event->refresh();
        $this->assertSame('https://video.example.test/old.m3u8', $event->stream_url);
        $this->assertSame(20, $event->fine_cut_before_seconds);
    }
}

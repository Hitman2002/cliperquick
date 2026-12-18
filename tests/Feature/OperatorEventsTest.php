<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Jobs\SendMimirApprovedClip;
use App\Models\Clip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\ClipProxyPreviewService;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class OperatorEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_sees_event_cards_on_events_page(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->finished()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'competition' => 'World Cup 2026',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/events')
            ->assertOk()
            ->assertSee('Spain – Argentina')
            ->assertSee('World Cup 2026');
    }

    public function test_event_cards_use_saved_logo_urls_without_requesting_sports_data(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Cached Home',
            'away_team' => 'Uncached Away',
            'competition' => 'Cached League',
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'competition_api_id' => 103,
            'home_club_logo_url' => 'https://example.com/home.png',
            'competition_logo_url' => 'https://example.com/league.png',
        ]);
        Cache::flush();
        Http::preventStrayRequests();

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/events')
            ->assertOk()
            ->assertSee('https://example.com/home.png')
            ->assertSee('https://example.com/league.png')
            ->assertSee('UNC');

        Http::assertNothingSent();
    }

    public function test_existing_event_logo_urls_can_be_saved_from_cached_records(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_club_api_id' => 101,
            'away_club_api_id' => 102,
            'competition_api_id' => 103,
        ]);
        Cache::put('sportsdata.club.101', ['logo_url' => 'https://example.com/home.png'], now()->addDay());
        Cache::put('sportsdata.club.102', ['crest_url' => 'https://example.com/away.png'], now()->addDay());
        Cache::put('sportsdata.competition.103', ['photo_url' => 'https://example.com/league.png'], now()->addDay());
        Http::preventStrayRequests();

        $this->artisan('events:backfill-logo-urls')->assertSuccessful();
        Cache::flush();

        $this->assertSame('https://example.com/home.png', $event->fresh()->home_club_logo_url);
        $this->actingAsAssignedOperator($operator, $event)->get('/operator/events')
            ->assertOk()
            ->assertSee('https://example.com/home.png')
            ->assertSee('https://example.com/away.png')
            ->assertSee('https://example.com/league.png');
        Http::assertNothingSent();
    }

    public function test_existing_event_reuses_saved_logo_url_for_the_same_club(): void
    {
        Event::factory()->create(['home_club_api_id' => 101, 'home_club_logo_url' => 'https://example.com/home.png']);
        $event = Event::factory()->create(['home_club_api_id' => 101]);
        Cache::flush();
        Http::preventStrayRequests();

        $this->artisan('events:backfill-logo-urls')->assertSuccessful();

        $this->assertSame('https://example.com/home.png', $event->fresh()->home_club_logo_url);
        Http::assertNothingSent();
    }

    public function test_event_edit_form_is_loaded_separately_from_the_events_page(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/events')
            ->assertOk()
            ->assertSee('data-event-edit-url="'.route('operator.events.edit', $event).'"', false)
            ->assertDontSee('id="edit-event-'.$event->id.'-modal"', false);

        $this->get(route('operator.events.edit', $event))
            ->assertOk()
            ->assertSee('id="edit-event-'.$event->id.'-modal"', false)
            ->assertSee('data-event-form', false)
            ->assertDontSee('id="operator-shell"', false);
    }

    public function test_events_can_be_filtered_by_team(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $franceEvent = Event::factory()->create(['home_team' => 'France', 'away_team' => 'England']);
        $brazilEvent = Event::factory()->create(['home_team' => 'Brazil', 'away_team' => 'Germany']);

        $response = $this->actingAsAssignedOperator($operator, [$franceEvent, $brazilEvent])->get('/operator/events?team=France');

        $response->assertOk()
            ->assertSee('France – England')
            ->assertDontSee('Brazil – Germany');
    }

    public function test_events_page_shows_empty_state_when_filters_match_nothing(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'France', 'away_team' => 'England']);

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/events?team=Nonexistent')
            ->assertOk()
            ->assertSee('Nema događaja za izabrane filtere');
    }

    public function test_event_date_filter_uses_utc_calendar_day(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Late Match',
            'kickoff_at' => '2026-11-01 23:30:00',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get('/operator/events?from=2026-11-01&to=2026-11-01')
            ->assertOk()
            ->assertSee('Late Match –');
        $this->get('/operator/events?from=2026-11-02&to=2026-11-02')
            ->assertOk()
            ->assertDontSee('Late Match –');
    }

    public function test_operator_can_open_event_detail_page(): void
    {
        Http::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->finished()->create([
            'home_team' => 'Spain',
            'away_team' => 'Argentina',
            'stream_url' => 'https://video.example.test/match.m3u8',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get("/operator/events/{$event->id}")
            ->assertOk()
            ->assertSee('Spain')
            ->assertSee('Argentina')
            ->assertSee('<option value="goal"', false)
            ->assertSee('<option value="penalty"', false)
            ->assertSee('<option value="foul"', false);
    }

    public function test_guest_cannot_open_event_detail_page(): void
    {
        $event = Event::factory()->create();

        $this->get("/operator/events/{$event->id}")->assertRedirect('/login');
    }

    public function test_event_page_separates_finished_and_combo_clips_from_that_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $approvedClip = Clip::factory()->for($event)->create(['type' => ClipType::Goal, 'status' => ClipStatus::Approved, 'player_name' => 'Approved Player']);
        $pendingClip = Clip::factory()->for($event)->create(['type' => ClipType::Goal, 'status' => ClipStatus::Pending, 'player_name' => 'Pending Player']);
        Clip::factory()->for(Event::factory())->create(['type' => ClipType::Goal, 'status' => ClipStatus::Approved, 'player_name' => 'Other Player']);

        $response = $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertDontSee('Other Player');

        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $finishPanel = $xpath->query('//*[@id="event-finish-panel"]')->item(0);
        $comboPanel = $xpath->query('//*[@id="event-combo-panel"]')->item(0);

        $this->assertNotNull($finishPanel);
        $this->assertNotNull($comboPanel);
        $this->assertFalse($finishPanel->hasAttribute('hidden'));
        $this->assertTrue($comboPanel->hasAttribute('hidden'));
        $this->assertStringContainsString('Approved Player', $finishPanel->textContent);
        $this->assertStringNotContainsString('Pending Player', $finishPanel->textContent);
        $this->assertStringContainsString('Pending Player', $comboPanel->textContent);
        $this->assertStringNotContainsString('Approved Player', $comboPanel->textContent);
        $this->assertSame('1', $xpath->query('//*[@data-clip-panel-count="finish"]')->item(0)->textContent);
        $this->assertSame('1', $xpath->query('//*[@data-clip-panel-count="combo"]')->item(0)->textContent);
        $this->assertCount(1, $xpath->query('//*[@id="event-finish-panel"]//*[@data-clip-id="'.$approvedClip->id.'"]'));
        $this->assertSame(ClipType::Goal->value, $xpath->query('//*[@id="event-finish-panel"]//*[@data-open-approved-clip]')->item(0)->getAttribute('data-clip-type'));
        $this->assertSame(ClipType::Goal->value, $xpath->query('//*[@id="event-finish-panel"]//*[@data-edit-clip]')->item(0)->getAttribute('data-clip-type'));
        $this->assertSame(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $pendingClip->id]), $xpath->query('//*[@id="event-combo-panel"]//a')->item(0)->getAttribute('href'));
    }

    public function test_combo_clip_exposes_team_side_when_streamcut_name_differs_from_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'home_team' => 'Hamburger SV',
            'away_team' => 'Schalke',
            'stream_url' => 'https://video.example.test/match.m3u8',
        ]);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Pending,
            'type' => ClipType::Goal,
            'team_name' => 'Schalke 04',
            'player_name' => 'M. Sylla',
        ]);
        $jobId = '1234567890abcdef';
        DB::table('streamcut_jobs')->insert([
            'id' => $jobId,
            'event_id' => $event->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('streamcut_highlights')->insert([
            'event_id' => $event->id,
            'job_id' => $jobId,
            'highlight_key' => hash('sha256', $jobId."\0".'test/side'),
            'external_id' => 'test/side',
            'group_id' => 'test',
            'variant' => 'main',
            'seq' => 1,
            'state' => 'final',
            'clip_id' => $clip->id,
            'payload' => json_encode([
                'inUtc' => '2026-11-01T12:34:00Z',
                'moments' => [['team' => ['side' => 'away']]],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $link = (new \DOMXPath($document))->query('//*[@data-open-combo-clip][@data-clip-id="'.$clip->id.'"]')->item(0);

        $this->assertNotNull($link);
        $this->assertSame('Schalke 04', $link->getAttribute('data-clip-team'));
        $this->assertSame('away', $link->getAttribute('data-clip-team-side'));
        $this->assertSame('M. Sylla', $link->getAttribute('data-clip-player'));
    }

    public function test_combo_clip_with_saved_context_can_open_in_the_event_editor(): void
    {
        Http::fake();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/match.m3u8',
            'fine_cut_before_seconds' => 20,
            'fine_cut_after_seconds' => 30,
        ]);
        $this->mock(ClipProxyPreviewService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('ensure')->times(3)->andReturn(['path' => 'clip-proxies/test/index.m3u8', 'cut_offset' => 0.0]);
        });
        $fallbackClip = Clip::factory()->for($event)->create(['status' => ClipStatus::Pending]);
        $jobId = '1234567890abcdef';
        DB::table('streamcut_jobs')->insert([
            'id' => $jobId,
            'event_id' => $event->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $clips = [];
        foreach ([
            ['player' => 'First Player', 'minute' => 34, 'start' => '12:34:00', 'end' => '12:34:10', 'duration' => 10],
            ['player' => 'Second Player', 'minute' => 35, 'start' => '12:35:00', 'end' => '12:35:15', 'duration' => 15],
            ['player' => 'Third Player', 'minute' => 36, 'start' => '12:36:00', 'end' => '12:36:20', 'duration' => 20],
        ] as $index => $moment) {
            $contextPath = "approved-clips/{$event->id}/combo-{$index}.mp4";
            Storage::disk('local')->put($contextPath, 'saved context');
            $clip = Clip::factory()->for($event)->create([
                'status' => ClipStatus::Pending,
                'type' => ClipType::Goal,
                'player_name' => $moment['player'],
                'minute' => $moment['minute'],
                'duration_seconds' => $moment['duration'],
                'context_video_path' => $contextPath,
                'context_cut_in_seconds' => 20,
                'context_cut_out_seconds' => 20 + $moment['duration'],
                'context_after_seconds' => 30,
            ]);
            $clips[] = $clip;
            DB::table('streamcut_highlights')->insert([
                'event_id' => $event->id,
                'job_id' => $jobId,
                'highlight_key' => hash('sha256', $jobId."\0"."test/{$index}"),
                'external_id' => "test/{$index}",
                'group_id' => 'test',
                'variant' => 'main',
                'seq' => $index + 1,
                'state' => 'final',
                'clip_id' => $clip->id,
                'payload' => json_encode([
                    'inUtc' => "2026-11-01T{$moment['start']}Z",
                    'outUtc' => "2026-11-01T{$moment['end']}Z",
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $response = $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $editorLinks = $xpath->query('//*[@id="event-combo-panel"]//a[@data-open-combo-clip]');
        $fallbackLink = $xpath->query('//*[@id="event-combo-panel"]//a[not(@data-open-combo-clip)]')->item(0);

        $this->assertCount(3, $editorLinks);
        $this->assertNotNull($fallbackLink);
        $this->assertSame('4', $xpath->query('//*[@data-clip-panel-count="combo"]')->item(0)->textContent);
        foreach ($clips as $index => $clip) {
            $editorLink = $xpath->query('//*[@id="event-combo-panel"]//a[@data-clip-id="'.$clip->id.'"]')->item(0);
            $marker = $xpath->query('//*[@data-match-marker][@data-clip-id="'.$clip->id.'"]')->item(0);

            $this->assertNotNull($editorLink);
            $this->assertNotNull($marker);
            $this->assertSame(route('operator.clips.context', $clip), $editorLink->getAttribute('data-context-url'));
            $this->assertSame(route('operator.clips.update', $clip), $editorLink->getAttribute('data-update-url'));
            $this->assertSame('20', $editorLink->getAttribute('data-context-original-in'));
            $this->assertSame((string) $clip->minute, $marker->getAttribute('data-minute'));
            $this->assertSame('0', $marker->getAttribute('data-approved'));

            $this->post(route('operator.clips.context', $clip))
                ->assertOk()
                ->assertJsonPath('format', 'hls')
                ->assertJsonPath('cutIn', 20)
                ->assertJsonPath('cutOut', 30 + $index * 5);
            $this->assertSame(ClipStatus::Pending, $clip->fresh()->status);
        }
        $this->assertSame(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $fallbackClip->id]), $fallbackLink->getAttribute('href'));
        $this->assertFalse($fallbackLink->hasAttribute('data-open-combo-clip'));
        $this->assertTrue($xpath->query('//*[@data-edit-method]')->item(0)->hasAttribute('disabled'));
        $this->assertTrue($xpath->query('//*[@data-edit-decision]')->item(0)->hasAttribute('disabled'));
    }

    public function test_match_timeline_marks_approved_and_pending_clips_from_this_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        Clip::factory()->for($event)->create(['minute' => 28, 'status' => ClipStatus::Approved]);
        Clip::factory()->for($event)->create(['minute' => 62, 'status' => ClipStatus::Pending]);
        Clip::factory()->for($event)->create(['minute' => 74, 'status' => ClipStatus::Declined]);
        Clip::factory()->for(Event::factory())->create(['minute' => 81, 'status' => ClipStatus::Approved]);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-match-track', false)
            ->assertSee('data-fine-track', false)
            ->assertSee('data-minute="28"', false)
            ->assertSee('data-minute="62"', false)
            ->assertDontSee('data-minute="74"', false)
            ->assertDontSee('data-minute="81"', false);
    }

    public function test_approved_clip_marker_exposes_both_cut_edges_for_the_precise_timeline(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'source_video_url' => $event->stream_url,
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 120,
            'duration_seconds' => 20,
            'occurred_at' => '2026-11-01 12:02:00',
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-approved="1"', false)
            ->assertSee('data-cut-out="120"', false)
            ->assertSee('data-end-epoch="1793534520000"', false);
    }

    public function test_admin_can_connect_an_hls_stream_to_an_event(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create();

        $this->actingAs($admin)->get(route('admin.events.create'))
            ->assertOk()
            ->assertSee($event->home_team)
            ->assertSee('Sačuvaj izvor');

        $this->actingAs($admin)->patch(route('admin.events.stream.update', $event), [
            'stream_url' => 'https://video.example.test/match.m3u8?token=signed',
        ])->assertRedirect();

        $this->assertSame('https://video.example.test/match.m3u8?token=signed', $event->fresh()->stream_url);
    }

    public function test_operator_cannot_see_or_change_hls_configuration(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/original.m3u8']);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertDontSee('Podešavanje HLS izvora')
            ->assertDontSee('Sačuvaj izvor');

        $this->actingAsAssignedOperator($operator, $event)->patch(route('admin.events.stream.update', $event), [
            'stream_url' => 'https://video.example.test/changed.m3u8',
        ])->assertForbidden();

        $this->actingAsAssignedOperator($operator, $event)->patch("/operator/events/{$event->id}/stream", [
            'stream_url' => 'https://video.example.test/changed.m3u8',
        ])->assertNotFound();

        $this->assertSame('https://video.example.test/original.m3u8', $event->fresh()->stream_url);
    }

    public function test_precise_cut_immediately_creates_an_approved_clip_on_the_event(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/match.m3u8',
            'streamcut_sport_event_id' => null,
            'streamcut_start_job_id' => null,
        ]);
        $videoPath = "approved-clips/{$event->id}/saved.mp4";
        $this->mock(ClipArchiveService::class, function (MockInterface $mock) use ($videoPath): void {
            $mock->shouldReceive('archive')->once()->andReturn($videoPath);
        });

        $this->actingAsAssignedOperator($operator, $event)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal_replay',
            'team_name' => $event->home_team,
            'minute' => 42,
            'cut_in_seconds' => 2400,
            'cut_out_seconds' => 2421,
            'occurred_at' => '2026-11-01T12:42:00.000Z',
        ])->assertRedirect(route('operator.events.show', $event))
            ->assertSessionHas('status', 'Klip je sačuvan i odobren.');

        $clip = $event->clips()->sole();
        $this->assertSame(ClipType::GoalReplay, $clip->type);
        $this->assertSame(ClipStatus::Approved, $clip->status);
        $this->assertSame(21, $clip->duration_seconds);
        $this->assertSame($event->stream_url, $clip->source_video_url);
        $this->assertSame($videoPath, $clip->video_path);
        $this->assertSame(2400, $clip->cut_in_seconds);
        $this->assertSame(2421, $clip->cut_out_seconds);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Goal (replay)')
            ->assertSee('Long Goal')
            ->assertViewHas('pendingCount', 0)
            ->assertSee('data-open-approved-clip data-clip-id="'.$clip->id.'"', false)
            ->assertSee('data-match-marker data-pivot-ms="" data-clip-id="'.$clip->id.'"', false);
    }

    public function test_precise_cut_from_mimir_hls_queues_the_approved_clip_for_sending(): void
    {
        Queue::fake();
        $playlistUrl = 'https://cliperquick.com/live-preview/mimir-test/index.m3u8';
        MimirStream::query()->create(['mimir_id' => 'recording-test-hls', 'playlist_url' => $playlistUrl]);
        $event = Event::factory()->create(['stream_url' => $playlistUrl]);
        $operator = User::factory()->create(['role' => 'operator']);
        $this->mock(ClipArchiveService::class, function (MockInterface $mock) use ($event): void {
            $mock->shouldReceive('archive')->once()->andReturn("approved-clips/{$event->id}/test.mp4");
        });

        $this->actingAsAssignedOperator($operator, $event)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 2,
            'cut_out_seconds' => 12,
            'occurred_at' => '2026-11-05T07:07:45.000Z',
        ])->assertRedirect(route('operator.events.show', $event));

        $clip = $event->clips()->sole();
        $this->assertSame(ClipStatus::Approved, $clip->status);
        Queue::assertPushed(SendMimirApprovedClip::class, fn (SendMimirApprovedClip $job) => $job->clipId === $clip->id
            && $job->payload['id'] === 'recording-test-hls'
            && $job->payload['start'] === 2000
            && $job->payload['end'] === 12000);
    }

    public function test_manual_cut_is_not_approved_when_video_cannot_be_archived(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        $this->mock(ClipArchiveService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('archive')->once()->andThrow(new ClipArchiveException('Snimak je istekao.'));
        });

        $this->actingAsAssignedOperator($operator, $event)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => 2400,
            'cut_out_seconds' => 2421,
            'occurred_at' => '2026-11-01T12:42:00.000Z',
        ])->assertSessionHasErrors(['cut_in_seconds']);

        $this->assertSame(0, $event->clips()->count());
    }

    public function test_precise_live_cut_keeps_frame_boundaries_from_form_values(): void
    {
        Queue::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/live.m3u8']);
        $endEpochMilliseconds = strtotime('2026-11-01T12:42:00Z') * 1000 + 180;
        $data = [
            'type' => 'goal',
            'team_name' => $event->home_team,
            'cut_in_seconds' => '100',
            'cut_out_seconds' => '105',
            'cut_in_milliseconds' => '100180',
            'cut_out_milliseconds' => '104160',
            'cut_end_epoch_milliseconds' => (string) $endEpochMilliseconds,
            'occurred_at' => '2026-11-01T12:42:00.180Z',
        ];

        $this->actingAsAssignedOperator($operator, $event)->postJson(route('operator.events.clips.store', $event), $data)
            ->assertStatus(202);

        $clip = $event->clips()->sole();
        $this->assertSame(100180, $clip->cut_in_milliseconds);
        $this->assertSame(104160, $clip->cut_out_milliseconds);
        $this->assertSame($endEpochMilliseconds, $clip->cut_end_epoch_milliseconds);
        $this->assertSame(4, $clip->duration_seconds);

        $this->postJson(route('operator.events.clips.store', $event), [
            ...$data,
            'cut_out_milliseconds' => '105140',
        ])->assertUnprocessable()->assertJsonValidationErrors('cut_out_milliseconds');
        $this->assertSame(1, $event->clips()->count());
    }

    public function test_operator_can_stream_an_archived_clip_but_guest_cannot(): void
    {
        Http::fake();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $clip = Clip::factory()->create(['source_video_url' => 'https://video.example.test/live.m3u8']);
        $clip->update(['video_path' => "approved-clips/{$clip->event_id}/123e4567-e89b-12d3-a456-426614174000.mp4"]);
        Storage::disk('local')->put($clip->video_path, 'mp4 data');

        $this->get(route('operator.clips.video', $clip))->assertRedirect('/login');
        $this->actingAsAssignedOperator($operator, $clip->event)->get(route('operator.clips.video', $clip))
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');
        $this->withHeader('Range', 'bytes=2-4')->get(route('operator.clips.video', $clip))
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 2-4/8');
        $this->actingAsAssignedOperator($operator, $clip->event)->get(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $clip->id]))
            ->assertOk()
            ->assertSee('src="'.route('operator.clips.video', $clip).'"', false)
            ->assertDontSee('data-hls-url="'.$clip->source_video_url.'"', false);
    }

    public function test_older_live_cut_without_video_is_not_presented_as_playable(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/live.m3u8']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'source_video_url' => $event->stream_url,
            'video_path' => null,
            'cut_in_seconds' => 610,
            'cut_out_seconds' => 633,
        ]);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Video fajl nije sačuvan');
        $this->get(route('operator.storage.show', $event))
            ->assertOk()
            ->assertSee('Video fajl nije dostupan')
            ->assertDontSee('data-hls-url="'.$clip->source_video_url.'"', false);
    }

    public function test_manual_cut_rejects_invalid_team_and_cut_points(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);

        $this->actingAsAssignedOperator($operator, $event)->post(route('operator.events.clips.store', $event), [
            'type' => 'goal',
            'team_name' => 'Unrelated team',
            'cut_in_seconds' => 100,
            'cut_out_seconds' => 90,
            'occurred_at' => '2026-11-01T12:42:00.000Z',
        ])->assertSessionHasErrors(['team_name', 'cut_out_seconds']);

        $this->assertSame(0, $event->clips()->count());
    }

    public function test_event_detail_shows_both_club_logos_resolved_from_sports_data_api(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::preventStrayRequests();

        Http::fake([
            '*/search*' => fn (Request $request): PromiseInterface => Http::response(['data' => match ($request['q']) {
                'Manchester City' => [['type' => 'club', 'id' => 34, 'display_name' => 'Manchester City']],
                'Manchester United' => [['type' => 'club', 'id' => 35, 'display_name' => 'Manchester United']],
                default => [],
            }]),
            '*/clubs/34' => Http::response(['data' => [
                'id' => 34,
                'name' => 'Manchester City',
                'logo_url' => 'https://media.api-sports.io/football/teams/50.png',
            ]]),
            '*/clubs/35' => Http::response(['data' => [
                'id' => 35,
                'name' => 'Manchester United',
                'logo_url' => 'https://media.api-sports.io/football/teams/33.png',
            ]]),
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Manchester City', 'away_team' => 'Manchester United']);

        $this->actingAsAssignedOperator($operator, $event)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('src="https://media.api-sports.io/football/teams/50.png"', false)
            ->assertSee('src="https://media.api-sports.io/football/teams/33.png"', false);
    }
}

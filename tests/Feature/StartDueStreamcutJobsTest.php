<?php

namespace Tests\Feature;

use App\EventStatus;
use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StartDueStreamcutJobsTest extends TestCase
{
    use RefreshDatabase;

    private const SRT_URL = 'srt://136.243.38.221:8890?streamid=read:ips-liv-2';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.streamcut.engine_base_url' => 'https://engine.example.test',
            'services.streamcut.engine_token' => 'test-token',
            'services.streamcut.callback_base_url' => 'https://hyperspeculatively-haemodynamic-obdulia.ngrok-free.dev',
            'services.streamcut.callback_secret' => str_repeat('s', 32),
        ]);
        Http::preventStrayRequests();
    }

    private function createSrtStream(): Stream
    {
        return Stream::query()->create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Test1',
            'protocol' => 'srt',
            'url' => self::SRT_URL,
        ]);
    }

    public function test_due_event_starts_one_job_without_requiring_an_active_stream(): void
    {
        Http::fake(['https://engine.example.test/jobs' => Http::response(['jobId' => '0123456789abcdef'], 202)]);
        $event = Event::factory()->create([
            'home_team' => 'Ipswich Town',
            'away_team' => 'Liverpool',
            'kickoff_at' => now()->subMinute(),
            'stream_url' => 'https://video.example.test/live.m3u8',
            'streamcut_stream_id' => $this->createSrtStream()->id,
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ]);

        $this->artisan('streamcut:start-due')->assertSuccessful();
        $this->artisan('streamcut:start-due')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://engine.example.test/jobs'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request->data() === [
                'sources' => [['itemId' => (string) $event->id, 'title' => 'Ipswich Town - Liverpool', 'stream' => self::SRT_URL]],
                'match' => ['mode' => 'live', 'sportEventId' => 'sr:sport_event:72221244'],
                'time' => ['utc' => true],
                'callback' => ['url' => 'https://hyperspeculatively-haemodynamic-obdulia.ngrok-free.dev/api/events/'.$event->id.'/streamcut'],
            ]);
        $this->assertSame('0123456789abcdef', $event->fresh()->streamcut_start_job_id);
        $this->assertNotNull($event->fresh()->streamcut_started_at);
    }

    public function test_due_srt_event_starts_without_a_sportradar_id(): void
    {
        Http::fake(['https://engine.example.test/jobs' => Http::response(['jobId' => 'fedcba9876543210'], 202)]);
        $event = Event::factory()->create([
            'kickoff_at' => now()->subMinute(),
            'streamcut_stream_id' => $this->createSrtStream()->id,
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => null,
        ]);

        $this->artisan('streamcut:start-due')->assertSuccessful();

        Http::assertSent(fn ($request) => $request->url() === 'https://engine.example.test/jobs'
            && $request->data()['match'] === ['mode' => 'live']
            && $request->data()['sources'][0]['stream'] === self::SRT_URL);
        $this->assertSame('fedcba9876543210', $event->fresh()->streamcut_start_job_id);
        $this->assertNull($event->fresh()->streamcut_sport_event_id);
    }

    public function test_legacy_engine_stream_name_error_retries_with_srt_path(): void
    {
        Http::fake(['https://engine.example.test/jobs' => Http::sequence()
            ->push(['error' => "'".self::SRT_URL."' is not a stream name: letters, digits, '.', '_', '-'"], 400)
            ->push(['jobId' => '0123456789abcdef'], 202)]);
        $event = Event::factory()->create([
            'kickoff_at' => now()->subMinute(),
            'streamcut_stream_id' => $this->createSrtStream()->id,
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ]);

        $this->artisan('streamcut:start-due')->assertSuccessful();

        Http::assertSentCount(2);
        $streams = Http::recorded()->map(fn ($pair) => $pair[0]->data()['sources'][0]['stream'])->all();
        $this->assertSame([self::SRT_URL, 'ips-liv-2'], $streams);
        $this->assertSame('0123456789abcdef', $event->fresh()->streamcut_start_job_id);
    }

    public function test_future_finished_and_unconfigured_events_are_not_sent(): void
    {
        Http::fake();
        $details = ['streamcut_stream_id' => $this->createSrtStream()->id, 'streamcut_source_path' => 'ips-liv-2', 'streamcut_sport_event_id' => 'sr:sport_event:72221244'];
        Event::factory()->create($details + ['kickoff_at' => now()->addHour()]);
        Event::factory()->create(['streamcut_source_path' => 'other-path', 'streamcut_sport_event_id' => 'sr:sport_event:72221245', 'kickoff_at' => now()->subMinute(), 'status' => EventStatus::Finished]);
        Event::factory()->create(['kickoff_at' => now()->subMinute()]);

        $this->artisan('streamcut:start-due')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_failed_request_is_retried_later_and_only_success_marks_it_started(): void
    {
        Http::fake(['https://engine.example.test/jobs' => Http::sequence()
            ->push(['error' => 'unavailable'], 503)
            ->push(['jobId' => 'fedcba9876543210'], 202)]);
        $event = Event::factory()->create([
            'kickoff_at' => now()->subMinute(),
            'streamcut_stream_id' => $this->createSrtStream()->id,
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ]);

        $this->artisan('streamcut:start-due')->assertSuccessful();
        $this->assertNull($event->fresh()->streamcut_started_at);
        $this->assertNotNull($event->fresh()->streamcut_start_error);

        $this->artisan('streamcut:start-due')->assertSuccessful();
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->artisan('streamcut:start-due')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame('fedcba9876543210', $event->fresh()->streamcut_start_job_id);
        $this->assertNull($event->fresh()->streamcut_start_error);
    }

    public function test_missing_credentials_never_make_an_outbound_request(): void
    {
        config(['services.streamcut.engine_token' => null]);
        Http::fake();
        $event = Event::factory()->create([
            'kickoff_at' => now()->subMinute(),
            'streamcut_stream_id' => $this->createSrtStream()->id,
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ]);

        $this->artisan('streamcut:start-due')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull($event->fresh()->streamcut_started_at);
    }

    public function test_event_without_linked_srt_url_is_not_sent(): void
    {
        Http::fake();
        $event = Event::factory()->create([
            'kickoff_at' => now()->subMinute(),
            'streamcut_source_path' => 'ips-liv-2',
            'streamcut_sport_event_id' => 'sr:sport_event:72221244',
        ]);

        $this->artisan('streamcut:start-due')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame('Event nema povezan SRT URL za Streamcut.', $event->fresh()->streamcut_start_error);
    }
}

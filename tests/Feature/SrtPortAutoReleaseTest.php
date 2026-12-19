<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use App\Services\SrtDvrManager;
use App\Services\SrtPortMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class SrtPortAutoReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_finished_job_with_quiet_signal_and_complete_archive_releases_port(): void
    {
        $event = $this->createJob();
        $feed = $this->feed();
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock) use ($feed): void {
            $mock->shouldReceive('statuses')->twice()->andReturn($feed);
            $mock->shouldReceive('switchMode')->once()->with(10020, 'closed');
        });
        $this->mock(SrtDvrManager::class, fn (MockInterface $mock) => $mock->shouldNotReceive('stop'));

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();

        $this->assertSame($event->streamcut_start_job_id, Cache::get('srt-port-auto-released-10020'));
    }

    public function test_active_dvr_is_stopped_before_port_can_be_released(): void
    {
        $this->createJob();
        $feed = $this->feed(['dvr' => [
            'active_session' => ['title' => 'Rennes - Dinamo Zg', 'seconds' => 7200],
            'archives' => [],
        ]]);
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock) use ($feed): void {
            $mock->shouldReceive('statuses')->once()->andReturn($feed);
            $mock->shouldNotReceive('switchMode');
        });
        $this->mock(SrtDvrManager::class, fn (MockInterface $mock) => $mock->shouldReceive('stop')->once()->with(10020));

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();

        $this->assertNull(Cache::get('srt-port-auto-released-10020'));
    }

    public function test_port_stays_open_when_job_is_not_done(): void
    {
        $event = $this->createJob();
        DB::table('streamcut_jobs')->where('id', $event->streamcut_start_job_id)->update(['status' => null]);
        $this->expectNoRelease($this->feed());

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();
    }

    public function test_port_stays_open_during_recent_preview(): void
    {
        $this->createJob();
        $this->expectNoRelease($this->feed(['last_preview_epoch' => now()->subMinutes(5)->getTimestamp()]));

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();
    }

    public function test_port_stays_open_until_storage_box_sync_is_complete(): void
    {
        $this->createJob();
        $archive = $this->archive();
        $archive['sync_state'] = 'syncing';
        $this->expectNoRelease($this->feed(['dvr' => ['active_session' => null, 'archives' => [$archive]]]));

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();
    }

    public function test_port_stays_open_if_signal_returns_before_closing(): void
    {
        $this->createJob();
        $quietFeed = $this->feed();
        $liveFeed = $this->feed(['receiving' => true]);
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock) use ($quietFeed, $liveFeed): void {
            $mock->shouldReceive('statuses')->twice()->andReturn($quietFeed, $liveFeed);
            $mock->shouldNotReceive('switchMode');
        });
        $this->mock(SrtDvrManager::class, fn (MockInterface $mock) => $mock->shouldNotReceive('stop'));

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();

        $this->assertNull(Cache::get('srt-port-auto-released-10020'));
    }

    public function test_port_stays_open_without_a_saved_archive(): void
    {
        $this->createJob();
        $this->expectNoRelease($this->feed(['dvr' => ['active_session' => null, 'archives' => []]]));

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();
    }

    public function test_previously_released_job_cannot_close_a_reopened_port(): void
    {
        $event = $this->createJob();
        Cache::forever('srt-port-auto-released-10020', $event->streamcut_start_job_id);
        $this->expectNoRelease($this->feed());

        $this->artisan('streamcut:auto-release-ports')->assertSuccessful();
    }

    public function test_dry_run_reports_eligible_port_without_closing_it(): void
    {
        $this->createJob();
        $feed = $this->feed();
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock) use ($feed): void {
            $mock->shouldReceive('statuses')->twice()->andReturn($feed);
            $mock->shouldNotReceive('switchMode');
        });
        $this->mock(SrtDvrManager::class, fn (MockInterface $mock) => $mock->shouldNotReceive('stop'));

        $this->artisan('streamcut:auto-release-ports', ['--dry-run' => true])
            ->expectsOutput('Portovi za oslobađanje: 10020')->assertSuccessful();

        $this->assertNull(Cache::get('srt-port-auto-released-10020'));
    }

    private function createJob(): Event
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00:00', 'UTC'));
        $user = User::factory()->create();
        $stream = Stream::query()->create([
            'user_id' => $user->id,
            'name' => 'Rennes - Dinamo Zg',
            'protocol' => 'srt',
            'url' => 'srt://127.0.0.1:8890?streamid=read:m-aux-tou',
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 22:00:00', 'UTC'));
        $event = Event::factory()->create([
            'home_team' => 'Rennes',
            'away_team' => 'Dinamo Zg',
            'kickoff_at' => CarbonImmutable::parse('2026-12-10 19:00:00', 'UTC'),
            'streamcut_stream_id' => $stream->id,
            'streamcut_start_job_id' => 'd741d34bcfca45be',
            'streamcut_started_at' => CarbonImmutable::parse('2026-12-10 19:00:00', 'UTC'),
        ]);
        DB::table('streamcut_jobs')->insert([
            'id' => $event->streamcut_start_job_id,
            'event_id' => $event->id,
            'status' => 'done',
            'last_seq' => 74,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::forget('srt-port-auto-released-10020');

        return $event;
    }

    /** @param array<string, mixed> $changes
     * @return array<int, array<string, mixed>>
     */
    private function feed(array $changes = []): array
    {
        return [array_replace([
            'port' => 10020,
            'mode' => 'streamid',
            'receiving' => false,
            'last_preview_epoch' => now()->subMinutes(20)->getTimestamp(),
            'dvr' => ['active_session' => null, 'archives' => [$this->archive()]],
        ], $changes)];
    }

    /** @return array<string, mixed> */
    private function archive(): array
    {
        return [
            'title' => 'Rennes - Dinamo Zg',
            'started_at' => now()->subHours(2)->toIso8601String(),
            'stopped_at' => now()->subMinutes(30)->toIso8601String(),
            'seconds' => 7200,
            'destination' => 'storage_box',
            'sync_state' => 'complete',
        ];
    }

    /** @param array<int, array<string, mixed>> $feed */
    private function expectNoRelease(array $feed): void
    {
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock) use ($feed): void {
            $mock->shouldReceive('statuses')->once()->andReturn($feed);
            $mock->shouldNotReceive('switchMode');
        });
        $this->mock(SrtDvrManager::class, fn (MockInterface $mock) => $mock->shouldNotReceive('stop'));
    }
}

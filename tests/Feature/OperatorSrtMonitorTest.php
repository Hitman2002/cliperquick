<?php

namespace Tests\Feature;

use App\Models\Stream;
use App\Models\User;
use App\Services\SrtDvrManager;
use App\Services\SrtPortMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class OperatorSrtMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_srt_monitor(): void
    {
        $this->get(route('operator.srt-monitor.index'))->assertRedirect(route('login'));
        $this->getJson(route('operator.srt-monitor.status'))->assertUnauthorized();
    }

    public function test_other_operator_cannot_see_or_switch_srt_ports(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'another@example.test']);

        $this->actingAs($operator)->get(route('operator.srt-monitor.index'))->assertNotFound();
        $this->getJson(route('operator.srt-monitor.status'))->assertNotFound();
        $this->post(route('operator.srt-monitor.update', 10020), ['mode' => 'plain'])->assertNotFound();
        $this->post(route('operator.srt-monitor.archive.start', 10020))->assertNotFound();
        $this->post(route('operator.srt-monitor.archive.stop', 10020))->assertNotFound();
        $this->get(route('operator.srt-monitor.archive.playlist', [10020, 'a596e7d9-30ac-4110-b750-8379c9b9a4b5']))
            ->assertNotFound();
    }

    public function test_owner_can_view_live_port_status(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock): void {
            $mock->shouldReceive('statuses')->once()->andReturn([[
                'port' => 10020,
                'name' => 'Rennes - Dinamo Zg',
                'mode' => 'streamid',
                'receiving' => true,
                'tracks' => ['H264'],
                'last_preview_at' => '10.12. 18:20:00',
                'video_resolution' => '1920 × 1080',
                'inbound_bytes' => 12345678,
                'inbound_frame_errors' => 0,
                'source_ready_at' => '2026-12-10T17:43:10Z',
                'dvr' => [
                    'preview_seconds' => 600,
                    'full_preview_seconds' => 7200,
                    'recording' => false,
                    'active_session' => null,
                    'archives' => [],
                ],
            ]]);
        });

        $this->actingAs($operator)->get(route('operator.srt-monitor.index'))
            ->assertOk()
            ->assertSee('Rennes - Dinamo Zg')
            ->assertSee('Signal stiže')
            ->assertSee('1920 × 1080')
            ->assertSee('Kontinuitet signala')
            ->assertSee('Ulazni bitrate')
            ->assertSee('Puni DVR u pregledu')
            ->assertSee('Sačuvaj sav dostupni DVR')
            ->assertSee('Storage Box · livestream-dvr')
            ->assertSee('Zatvori port')
            ->assertSee('Prebaci na režim bez ID-a');
    }

    public function test_owner_sees_waiting_signal_without_a_storage_box_progress_bar(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $session = (string) Str::uuid();
        $archive = [
            'id' => $session,
            'title' => 'Auxerre - Toulouse',
            'destination' => 'storage_box',
            'seconds' => 0,
            'size_bytes' => 271,
            'is_current' => true,
            'stopped_at' => null,
            'sync_state' => 'syncing',
            'sync_percent' => 77.8,
        ];
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock) use ($archive): void {
            $mock->shouldReceive('statuses')->once()->andReturn([[
                'port' => 10020,
                'name' => 'Auxerre - Toulouse',
                'mode' => 'streamid',
                'receiving' => false,
                'tracks' => [],
                'last_preview_at' => null,
                'video_resolution' => null,
                'inbound_bytes' => null,
                'inbound_frame_errors' => null,
                'source_ready_at' => null,
                'dvr' => [
                    'preview_seconds' => 0,
                    'full_preview_seconds' => 0,
                    'recording' => false,
                    'active_session' => $archive,
                    'archives' => [$archive],
                ],
            ]]);
        });

        $response = $this->actingAs($operator)->get(route('operator.srt-monitor.index'));

        $response->assertOk()->assertSee('Storage Box · čeka signal')->assertSee('Čeka signal');
        $this->assertSame(1, preg_match('/data-dvr-progress-wrap[^>]* hidden /', $response->getContent()));
    }

    public function test_owner_can_read_status_json(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock): void {
            $mock->shouldReceive('statuses')->once()->andReturn([[
                'port' => 10020,
                'name' => 'Rennes - Dinamo Zg',
                'mode' => 'plain',
                'receiving' => false,
                'tracks' => [],
                'last_preview_at' => null,
                'video_resolution' => null,
                'inbound_bytes' => null,
                'inbound_frame_errors' => null,
                'source_ready_at' => null,
            ]]);
        });

        $response = $this->actingAs($operator)->getJson(route('operator.srt-monitor.status'))
            ->assertOk()
            ->assertJsonPath('feeds.0.mode', 'plain')
            ->assertJsonPath('feeds.0.receiving', false)
            ->assertJsonPath('feeds.0.video_resolution', null);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_owner_can_switch_only_known_ports_to_a_valid_mode(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock): void {
            $mock->shouldReceive('switchMode')->once()->with(10020, 'plain');
        });

        $this->actingAs($operator)->post(route('operator.srt-monitor.update', 10020), ['mode' => 'plain'])
            ->assertRedirect(route('operator.srt-monitor.index'));
        $this->post(route('operator.srt-monitor.update', 10020), ['mode' => 'invalid'])
            ->assertSessionHasErrors('mode');
        $this->post('/operator/srt-monitor/10028/mode', ['mode' => 'plain'])
            ->assertNotFound();
    }

    public function test_owner_can_close_a_known_port(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $this->mock(SrtPortMonitor::class, function (MockInterface $mock): void {
            $mock->shouldReceive('switchMode')->once()->with(10020, 'closed');
        });

        $this->actingAs($operator)->post(route('operator.srt-monitor.update', 10020), ['mode' => 'closed'])
            ->assertRedirect(route('operator.srt-monitor.index'));
    }

    public function test_owner_can_start_and_stop_full_dvr_without_deleting_the_archive(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $this->mock(SrtDvrManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('start')->once()->with(10020, 'storage_box');
            $mock->shouldReceive('stop')->once()->with(10020);
        });

        $this->actingAs($operator)->post(route('operator.srt-monitor.archive.start', 10020), ['destination' => 'storage_box'])
            ->assertRedirect(route('operator.srt-monitor.index'))
            ->assertSessionHas('status', 'Prenos dostupnog DVR-a na Storage Box je pokrenut i nastavlja se dok stižu novi segmenti.');
        $this->post(route('operator.srt-monitor.archive.start', 10020), ['destination' => 'other'])
            ->assertSessionHasErrors('destination');
        $this->post(route('operator.srt-monitor.archive.start', 10020), [])
            ->assertSessionHasErrors('destination');
        $this->post(route('operator.srt-monitor.archive.stop', 10020))
            ->assertRedirect(route('operator.srt-monitor.index'))
            ->assertSessionHas('status', 'Dalje čuvanje je zaustavljeno. Postojeći snimak je sačuvan.');
    }

    public function test_owner_can_rename_only_a_stream_assigned_to_a_known_port(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $stream = Stream::query()->create([
            'user_id' => $operator->id,
            'name' => 'Stari meč',
            'protocol' => 'srt',
            'url' => 'srt://127.0.0.1:8890?streamid=read:m-aux-tou',
        ]);

        $this->actingAs($operator)->post(route('operator.srt-monitor.rename', 10020), ['name' => 'Novi meč'])
            ->assertRedirect(route('operator.srt-monitor.index'));
        $this->assertSame('Novi meč', $stream->fresh()->name);
        $this->post(route('operator.srt-monitor.rename', 10020), ['name' => 'x'])
            ->assertSessionHasErrors('name');
        $this->post('/operator/srt-monitor/10025/name', ['name' => 'Novi meč'])
            ->assertNotFound();
    }

    public function test_owner_can_play_a_saved_archive_through_private_routes(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $session = (string) Str::uuid();
        $directory = storage_path('app/private/srt-archives/10020/'.$session);
        File::ensureDirectoryExists($directory);
        File::put($directory.'/index.m3u8', "#EXTM3U\n#EXTINF:2.000,\nsegment_000001.ts\n");
        File::put($directory.'/segment_000001.ts', 'packet');

        try {
            $this->actingAs($operator)->get(route('operator.srt-monitor.archive.show', [10020, $session]))
                ->assertOk()
                ->assertSee('Sačuvani DVR');
            $this->get(route('operator.srt-monitor.archive.playlist', [10020, $session]))
                ->assertOk()
                ->assertSee(route('operator.srt-monitor.archive.segment', [10020, $session, 'segment_000001.ts']), false);
            $this->get(route('operator.srt-monitor.archive.segment', [10020, $session, 'segment_000001.ts']))
                ->assertOk();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_owner_receives_preserved_segments_in_private_archive_playlist(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'email' => 'n_stankovic@cliperquick.com']);
        $session = (string) Str::uuid();
        $directory = storage_path('app/private/srt-archives/10020/'.$session);
        File::ensureDirectoryExists($directory);
        File::put($directory.'/seed-index.m3u8', "#EXTM3U\n#EXT-X-TARGETDURATION:2\n#EXTINF:2.000,\nsegment_seed_000000.ts\n");
        File::put($directory.'/segment_seed_000000.ts', 'preserved packet');

        try {
            $this->actingAs($operator)->get(route('operator.srt-monitor.archive.show', [10020, $session]))
                ->assertOk();
            $this->get(route('operator.srt-monitor.archive.playlist', [10020, $session]))
                ->assertOk()
                ->assertSee(route('operator.srt-monitor.archive.segment', [10020, $session, 'segment_seed_000000.ts']), false);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}

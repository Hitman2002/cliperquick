<?php

namespace Tests\Feature;

use App\Services\SrtDvrManager;
use App\Services\SrtDvrStorageBox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class SrtDvrManagerTest extends TestCase
{
    public function test_dvr_duration_uses_recorded_hls_segments(): void
    {
        $playlist = tempnam(sys_get_temp_dir(), 'srt-dvr-');
        File::put($playlist, "#EXTM3U\n#EXTINF:2.000,\nsegment_1.ts\n#EXTINF:3.500,\nsegment_2.ts\n");

        try {
            $this->assertSame(6, app(SrtDvrManager::class)->playlistSeconds($playlist));
        } finally {
            File::delete($playlist);
        }
    }

    public function test_waiting_archive_has_no_transfer_percent_and_excludes_local_sync_status_after_recording_starts(): void
    {
        $session = (string) Str::uuid();
        $portDirectory = storage_path('app/private/srt-archives/10020');
        $archiveDirectory = $portDirectory.'/'.$session;
        $metadata = json_encode([
            'id' => $session,
            'port' => 10020,
            'title' => 'Auxerre - Toulouse',
            'destination' => 'storage_box',
            'started_at' => now('UTC')->toIso8601String(),
            'stopped_at' => null,
        ], JSON_THROW_ON_ERROR);
        $playlist = "#EXTM3U\n#EXTINF:2.000,\nsegment_123.ts\n";
        File::ensureDirectoryExists($archiveDirectory);
        File::put($portDirectory.'/active.json', json_encode(['id' => $session], JSON_THROW_ON_ERROR));
        File::put($archiveDirectory.'/metadata.json', $metadata);
        File::put($archiveDirectory.'/sync-status.json', json_encode(['state' => 'syncing'], JSON_THROW_ON_ERROR));
        $this->mock(SrtDvrStorageBox::class, function (MockInterface $mock) use ($session, $metadata, $playlist): void {
            $mock->shouldReceive('progressPercent')->once()
                ->with(10020, $session, strlen($metadata) + strlen($playlist) + 6)
                ->andReturn(50.0);
        });

        try {
            Cache::forget('srt-dvr-overview-10020');
            $waiting = app(SrtDvrManager::class)->overview(10020);

            $this->assertSame(0, $waiting['active_session']['seconds']);
            $this->assertNull($waiting['active_session']['sync_percent']);

            File::put($archiveDirectory.'/index.m3u8', $playlist);
            File::put($archiveDirectory.'/segment_123.ts', 'video!');
            Cache::forget('srt-dvr-overview-10020');
            $recording = app(SrtDvrManager::class)->overview(10020);

            $this->assertSame(2, $recording['active_session']['seconds']);
            $this->assertSame(50.0, $recording['active_session']['sync_percent']);
        } finally {
            Cache::forget('srt-dvr-overview-10020');
            File::deleteDirectory($archiveDirectory);
            File::delete($portDirectory.'/active.json');
        }
    }

    public function test_archive_file_rejects_unknown_ports_and_path_traversal(): void
    {
        $dvr = app(SrtDvrManager::class);

        $this->assertNull($dvr->archiveFile(10020, '../private', 'index.m3u8'));
        $this->assertNull($dvr->archiveFile(10020, 'a596e7d9-30ac-4110-b750-8379c9b9a4b5', '../secret.ts'));
        $this->expectException(\RuntimeException::class);
        $dvr->archiveFile(10028, 'a596e7d9-30ac-4110-b750-8379c9b9a4b5', 'index.m3u8');
    }

    public function test_available_full_preview_is_preserved_and_joined_with_new_recording(): void
    {
        $previewDirectory = public_path('live-preview/m-aux-tou');
        $session = (string) Str::uuid();
        $archiveDirectory = storage_path('app/private/srt-archives/10020/'.$session);
        File::ensureDirectoryExists($previewDirectory);
        File::put($previewDirectory.'/segment_900001.ts', 'first packet');
        File::put($previewDirectory.'/segment_900002.ts', 'second packet');
        File::put($previewDirectory.'/full-index.m3u8', "#EXTM3U\n#EXT-X-TARGETDURATION:3\n#EXTINF:2.000,\nsegment_900001.ts\n#EXTINF:2.500,\nsegment_900002.ts\n");

        try {
            $dvr = app(SrtDvrManager::class);
            $dvr->preserveAvailablePreview(10020, $session);
            File::delete($previewDirectory.'/segment_900001.ts');
            File::delete($previewDirectory.'/segment_900002.ts');
            File::put($archiveDirectory.'/index.m3u8', "#EXTM3U\n#EXT-X-TARGETDURATION:3\n#EXTINF:3.000,\nsegment_900003.ts\n");
            File::put($archiveDirectory.'/segment_900003.ts', 'new packet');

            $playlist = $dvr->archivePlaylist(10020, $session);

            $this->assertSame(5, $dvr->playlistSeconds($archiveDirectory.'/seed-index.m3u8'));
            $this->assertSame('first packet', File::get($dvr->archiveFile(10020, $session, 'segment_seed_000000.ts')));
            $this->assertSame(1, substr_count($playlist, '#EXT-X-DISCONTINUITY'));
            $this->assertStringContainsString("segment_seed_000001.ts\n#EXT-X-DISCONTINUITY\n#EXTINF:3.000,\nsegment_900003.ts", $playlist);
        } finally {
            File::delete($previewDirectory.'/full-index.m3u8');
            File::delete($previewDirectory.'/segment_900001.ts');
            File::delete($previewDirectory.'/segment_900002.ts');
            File::deleteDirectory($archiveDirectory);
        }
    }

    public function test_stopping_a_recording_preserves_its_playlist_when_the_process_truncates_it(): void
    {
        $session = (string) Str::uuid();
        $portDirectory = storage_path('app/private/srt-archives/10020');
        $archiveDirectory = $portDirectory.'/'.$session;
        $playlistPath = $archiveDirectory.'/index.m3u8';
        $playlist = "#EXTM3U\n#EXT-X-TARGETDURATION:2\n#EXTINF:2.000,\nsegment_123.ts\n";
        File::ensureDirectoryExists($archiveDirectory);
        File::put($portDirectory.'/active.json', json_encode(['id' => $session], JSON_THROW_ON_ERROR));
        File::put($archiveDirectory.'/metadata.json', json_encode([
            'id' => $session,
            'port' => 10020,
            'title' => 'Novi meč',
            'destination' => 'local',
            'started_at' => now('UTC')->toIso8601String(),
            'stopped_at' => null,
        ], JSON_THROW_ON_ERROR));
        File::put($playlistPath, $playlist);
        $dvr = new class(app(SrtDvrStorageBox::class), $playlistPath) extends SrtDvrManager
        {
            public function __construct(SrtDvrStorageBox $storageBox, private string $playlistPath)
            {
                parent::__construct($storageBox);
            }

            protected function control(int $port, string $action): void
            {
                if ($action === 'stop') {
                    File::put($this->playlistPath, "\n");
                }
            }
        };

        try {
            $dvr->stop(10020);

            $this->assertSame($playlist."\n#EXT-X-ENDLIST\n", File::get($playlistPath));
            $this->assertFalse(File::exists($portDirectory.'/active.json'));
            $this->assertNotNull(json_decode(File::get($archiveDirectory.'/metadata.json'), true)['stopped_at']);
        } finally {
            File::deleteDirectory($archiveDirectory);
            File::delete($portDirectory.'/active.json');
        }
    }
}

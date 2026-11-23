<?php

namespace Tests\Feature;

use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Models\Event;
use App\Services\ClipArchiveService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ClipArchiveCopyTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([3.25, 5.25])]
    #[TestWith([2.25, 3.25])]
    public function test_dvr_export_copies_original_packets_from_a_keyframe(float $start, float $end): void
    {
        Storage::fake('local');
        $fixture = $this->createFixture();

        try {
            $event = Event::factory()->create(['stream_url' => 'http://127.0.0.1:8000/live-preview/'.basename($fixture['directory']).'/index.m3u8']);

            $path = app(ClipArchiveService::class)->archiveInterval($event, $fixture['start']->addSeconds($start), $fixture['start']->addSeconds($end));

            Storage::disk('local')->assertExists($path);
            $this->assertOriginalMedia($fixture['playlist'], Storage::disk('local')->path($path), $start, $end);
        } finally {
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_dvr_export_uses_original_stream_when_proxy_playlist_has_no_segments(): void
    {
        Storage::fake('local');
        $fixture = $this->createFixture();
        $streamPath = basename($fixture['directory']);
        $originalDirectory = storage_path('app/private/stream-originals/'.$streamPath);
        File::ensureDirectoryExists($originalDirectory);

        try {
            foreach (File::files($fixture['directory']) as $file) {
                File::copy($file->getPathname(), $originalDirectory.'/'.$file->getFilename());
            }
            File::put($fixture['playlist'], "#EXTM3U\n");
            $event = Event::factory()->create([
                'stream_url' => 'http://127.0.0.1:8000/live-preview/'.$streamPath.'/index.m3u8',
                'streamcut_source_path' => $streamPath,
            ]);

            $path = app(ClipArchiveService::class)->archiveInterval($event, $fixture['start']->addSeconds(3.25), $fixture['start']->addSeconds(5.25));

            Storage::disk('local')->assertExists($path);
            $this->assertOriginalMedia($originalDirectory.'/index.m3u8', Storage::disk('local')->path($path), 3.25, 5.25);
        } finally {
            File::deleteDirectory($originalDirectory);
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_live_export_aligns_proxy_time_to_matching_original_audio(): void
    {
        Storage::fake('local');
        $fixture = $this->createFixture();
        $streamPath = basename($fixture['directory']);
        $originalDirectory = storage_path('app/private/stream-originals/'.$streamPath);
        File::ensureDirectoryExists($originalDirectory);

        try {
            foreach (File::files($fixture['directory']) as $file) {
                File::copy($file->getPathname(), $originalDirectory.'/'.$file->getFilename());
            }
            $playlist = File::get($fixture['playlist']);
            File::put($fixture['playlist'], preg_replace_callback(
                '/#EXT-X-PROGRAM-DATE-TIME:([^\n]+)/',
                fn (array $matches): string => '#EXT-X-PROGRAM-DATE-TIME:'.CarbonImmutable::parse($matches[1])->addSeconds(1)->toIso8601String(),
                $playlist,
            ));
            $event = Event::factory()->create([
                'stream_url' => 'http://127.0.0.1:8000/live-preview/'.$streamPath.'/index.m3u8',
                'streamcut_source_path' => $streamPath,
            ]);

            $aligned = app(ClipArchiveService::class)->archive($event, $fixture['start']->addSeconds(5), 2);
            $expected = app(ClipArchiveService::class)->archiveInterval($event, $fixture['start']->addSeconds(2), $fixture['start']->addSeconds(4));

            $this->assertSame($this->videoFrames(Storage::disk('local')->path($expected)), $this->videoFrames(Storage::disk('local')->path($aligned)));
            $this->assertOriginalMedia($originalDirectory.'/index.m3u8', Storage::disk('local')->path($aligned), 2, 4);
        } finally {
            File::deleteDirectory($originalDirectory);
            File::deleteDirectory($fixture['directory']);
        }
    }

    #[TestWith(['hls'])]
    #[TestWith(['mp4'])]
    public function test_context_export_preserves_original_video_frames_and_audio_packets(string $format): void
    {
        Storage::fake('local');
        $fixture = $this->createFixture();

        try {
            $event = Event::factory()->create(['stream_url' => 'http://127.0.0.1:8000/live-preview/'.basename($fixture['directory']).'/index.m3u8']);
            $archive = app(ClipArchiveService::class);
            $context = $this->contextPath($format, $fixture, $event);
            $clip = Clip::factory()->for($event)->make(['context_video_path' => $context]);

            $path = $archive->trimStoredContext($clip, 3, 5);

            Storage::disk('local')->assertExists($path);
            $this->assertOriginalMedia($fixture['playlist'], Storage::disk('local')->path($path), 3, 5);
        } finally {
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_remote_mp4_export_preserves_original_video_frames_and_audio_packets(): void
    {
        Storage::fake('local');
        $fixture = $this->createFixture();
        $server = null;

        try {
            $source = $fixture['directory'].'/source.mp4';
            (new Process(['ffmpeg', '-v', 'error', '-i', $fixture['playlist'], '-map', '0:v:0', '-map', '0:a:0', '-c', 'copy', '-movflags', '+faststart', '-y', $source]))->mustRun();
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            $this->assertIsResource($socket);
            $address = stream_socket_get_name($socket, false);
            fclose($socket);
            $server = new Process([PHP_BINARY, '-S', $address, '-t', $fixture['directory']]);
            $server->start();
            $this->assertTrue($server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'Development Server')));
            $event = Event::factory()->create();

            $path = app(ClipArchiveService::class)->archiveRemoteMp4($event, 'http://'.$address.'/source.mp4', 3, 5);

            Storage::disk('local')->assertExists($path);
            $this->assertOriginalMedia($source, Storage::disk('local')->path($path), 3, 5);
        } finally {
            $server?->stop();
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_saved_recording_can_be_cut_locally_without_an_http_session(): void
    {
        Storage::fake('local');
        Http::fake();
        $fixture = $this->createFixture();

        try {
            $event = Event::factory()->create();
            $source = $this->contextPath('mp4', $fixture, $event);
            Storage::disk('local')->copy($source, $event->recordingPath());

            $path = app(ClipArchiveService::class)->archiveRemoteMp4($event, route('operator.events.recording', $event), 3, 5);

            Storage::disk('local')->assertExists($path);
            $this->assertOriginalMedia(Storage::disk('local')->path($event->recordingPath()), Storage::disk('local')->path($path), 3, 5);
            Http::assertNothingSent();
        } finally {
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_finished_clip_trim_copies_original_packets_at_a_fractional_boundary(): void
    {
        Storage::fake('local');
        $fixture = $this->createFixture();

        try {
            $event = Event::factory()->create();
            $source = $this->contextPath('mp4', $fixture, $event);
            $clip = Clip::factory()->for($event)->make(['video_path' => $source, 'duration_seconds' => 5]);

            $path = app(ClipArchiveService::class)->trimFinishedClip($clip, 1.24, 3.24);

            $this->assertOriginalMedia(Storage::disk('local')->path($source), Storage::disk('local')->path($path), 1.24, 3.24);
        } finally {
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_dvr_trim_copies_original_packets_at_a_fractional_boundary(): void
    {
        Storage::fake('local');
        Http::fake();
        $fixture = $this->createFixture();

        try {
            $event = Event::factory()->create();
            $source = $this->contextPath('mp4', $fixture, $event);
            Storage::disk('local')->copy($source, $event->recordingPath());

            $path = app(ClipArchiveService::class)->archiveRemoteMp4($event, route('operator.events.recording', $event), 1.24, 3.24);

            $this->assertOriginalMedia(Storage::disk('local')->path($source), Storage::disk('local')->path($path), 1.24, 3.24);
            Http::assertNothingSent();
        } finally {
            File::deleteDirectory($fixture['directory']);
        }
    }

    public function test_missing_saved_recording_does_not_fall_back_to_an_http_download(): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        $this->expectException(ClipArchiveException::class);
        $this->expectExceptionMessage('Sačuvani snimak događaja trenutno nije dostupan.');

        app(ClipArchiveService::class)->archiveRemoteMp4($event, route('operator.events.recording', $event), 3, 5);
    }

    /**
     * @return array{directory: string, playlist: string, start: CarbonImmutable}
     */
    private function createFixture(): array
    {
        $directory = public_path('live-preview/copy-test-'.Str::random(8));
        File::ensureDirectoryExists($directory);
        $playlist = $directory.'/index.m3u8';
        $start = CarbonImmutable::parse('2026-11-01T12:00:00Z');

        try {
            (new Process([
                'ffmpeg', '-hide_banner', '-loglevel', 'error',
                '-f', 'lavfi', '-i', 'testsrc2=size=160x90:rate=25',
                '-f', 'lavfi', '-i', 'sine=frequency=997:sample_rate=48000',
                '-t', '6', '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '18',
                '-g', '50', '-keyint_min', '50', '-sc_threshold', '0', '-bf', '2',
                '-c:a', 'aac', '-b:a', '192k',
                '-f', 'hls', '-hls_time', '2', '-hls_list_size', '0',
                '-hls_segment_filename', $directory.'/segment_%06d.ts', '-y', $playlist,
            ]))->mustRun();
            $offset = 0.0;
            $lines = [];
            foreach (File::lines($playlist) as $line) {
                if (preg_match('/^#EXTINF:([0-9.]+)/', $line, $matches)) {
                    $lines[] = '#EXT-X-PROGRAM-DATE-TIME:'.$start->addSeconds($offset)->toIso8601String();
                    $offset += (float) $matches[1];
                }
                $lines[] = $line;
            }
            File::put($playlist, implode("\n", $lines)."\n");
        } catch (\Throwable $exception) {
            File::deleteDirectory($directory);
            throw $exception;
        }

        return ['directory' => $directory, 'playlist' => $playlist, 'start' => $start];
    }

    /**
     * @param  array{directory: string, playlist: string, start: CarbonImmutable}  $fixture
     */
    private function contextPath(string $format, array $fixture, Event $event): string
    {
        if ($format === 'hls') {
            return app(ClipArchiveService::class)->archiveHlsInterval($event, $fixture['start'], $fixture['start']->addSeconds(5.5))['path'];
        }

        $path = 'approved-clips/'.$event->id.'/'.Str::uuid().'.mp4';
        File::ensureDirectoryExists(dirname(Storage::disk('local')->path($path)));
        (new Process(['ffmpeg', '-v', 'error', '-i', $fixture['playlist'], '-map', '0:v:0', '-map', '0:a:0', '-c', 'copy', '-movflags', '+faststart', '-y', Storage::disk('local')->path($path)]))->mustRun();

        return $path;
    }

    private function assertOriginalMedia(string $source, string $output, float $start, float $end): void
    {
        $sourceFrames = $this->videoFrames($source);
        $outputFrames = $this->videoFrames($output);
        $this->assertNotEmpty($outputFrames);
        $this->assertSame([], array_values(array_diff($outputFrames, $sourceFrames)), 'Video frames must be copied without recompression.');
        $firstFrame = array_search($outputFrames[0], $sourceFrames, true);
        $lastFrame = array_search($outputFrames[array_key_last($outputFrames)], $sourceFrames, true);
        $this->assertIsInt($firstFrame);
        $this->assertIsInt($lastFrame);
        $this->assertLessThanOrEqual((int) floor($start * 25), $firstFrame, 'The cut must include the requested IN point.');
        $this->assertGreaterThanOrEqual(max(0, (int) floor(($start - 2) * 25)), $firstFrame, 'Preroll must stay within the selected keyframe interval.');
        $this->assertGreaterThanOrEqual((int) floor($end * 25) - 3, $lastFrame, 'The cut must retain the requested ending.');
        $sourceAudio = $this->audioFrames($source);
        $outputAudio = $this->audioFrames($output);
        $this->assertNotEmpty($outputAudio);
        $this->assertSame([], array_values(array_diff($outputAudio, $sourceAudio)), 'AAC packets must be copied without recompression.');
        $probe = new Process(['ffprobe', '-v', 'error', '-select_streams', 'v:0', '-read_intervals', '%+#1', '-show_packets', '-show_entries', 'packet=flags', '-of', 'json', $output]);
        $probe->mustRun();
        $metadata = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('K', $metadata['packets'][0]['flags']);
    }

    /**
     * @return list<string>
     */
    private function videoFrames(string $input): array
    {
        $process = new Process(['ffmpeg', '-v', 'error', '-xerror', '-i', $input, '-map', '0:v:0', '-vf', 'setpts=PTS-STARTPTS', '-f', 'framemd5', '-']);
        $process->mustRun();
        $hashes = [];
        foreach (explode("\n", $process->getOutput()) as $line) {
            if ($line !== '' && ! str_starts_with($line, '#')) {
                $hashes[] = trim(explode(',', $line)[5]);
            }
        }

        return $hashes;
    }

    /**
     * @return list<string>
     */
    private function audioFrames(string $input): array
    {
        $process = new Process(['ffmpeg', '-v', 'error', '-i', $input, '-map', '0:a:0', '-c:a', 'copy', '-f', 'adts', '-']);
        $process->mustRun();
        $data = $process->getOutput();
        $hashes = [];
        $offset = 0;
        while ($offset + 7 <= strlen($data)) {
            $length = ((ord($data[$offset + 3]) & 3) << 11) | (ord($data[$offset + 4]) << 3) | (ord($data[$offset + 5]) >> 5);
            $header = (ord($data[$offset + 1]) & 1) === 1 ? 7 : 9;
            $this->assertGreaterThanOrEqual($header, $length);
            $hashes[] = hash('sha256', substr($data, $offset + $header, $length - $header));
            $offset += $length;
        }
        $this->assertSame(strlen($data), $offset);

        return $hashes;
    }
}

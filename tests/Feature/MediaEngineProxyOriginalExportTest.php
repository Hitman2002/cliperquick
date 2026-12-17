<?php

namespace Tests\Feature;

use App\Services\MediaEngine\OriginalDvrClipExporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MediaEngineProxyOriginalExportTest extends TestCase
{
    public function test_export_rejects_unsafe_or_incomplete_playlist_before_ffmpeg(): void
    {
        $root = storage_path('app/media-engine-fixtures/test-'.Str::random(10));
        File::ensureDirectoryExists($root);

        try {
            File::put($root.'/index.m3u8', "#EXTM3U\n#EXTINF:2.0,\n../private/secret.ts\n");
            try {
                app(OriginalDvrClipExporter::class)->export($root.'/index.m3u8', 0.5, 1.5, 25, $root.'/clip.mp4');
                $this->fail('Unsafe segment path was accepted.');
            } catch (\InvalidArgumentException $exception) {
                $this->assertStringContainsString('unsafe segment', $exception->getMessage());
            }

            File::put($root.'/segment_000000.ts', 'synthetic');
            File::put($root.'/index.m3u8', "#EXTM3U\n#EXTINF:2.0,\nsegment_000000.ts\n");
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('not fully recorded');
            app(OriginalDvrClipExporter::class)->export($root.'/index.m3u8', 1.5, 3.5, 25, $root.'/clip.mp4');
        } finally {
            File::deleteDirectory($root);
        }
    }

    #[TestWith(['25', 25.0])]
    #[TestWith(['30', 30.0])]
    #[TestWith(['50', 50.0])]
    #[TestWith(['60000/1001', 60000 / 1001])]
    public function test_proxy_marks_export_original_frames_and_all_audio_tracks(string $rate, float $fps): void
    {
        $root = storage_path('app/media-engine-fixtures/test-'.Str::random(10));
        $original = $root.'/original';
        $proxy = $root.'/proxy';
        File::ensureDirectoryExists($original);
        File::ensureDirectoryExists($proxy);

        try {
            $this->runProcess(['ffmpeg', '-hide_banner', '-loglevel', 'error',
                '-f', 'lavfi', '-i', 'testsrc2=size=320x180:rate='.$rate,
                '-f', 'lavfi', '-i', 'sine=frequency=997:sample_rate=48000',
                '-f', 'lavfi', '-i', 'sine=frequency=503:sample_rate=48000',
                '-t', '6', '-map', '0:v:0', '-map', '1:a:0', '-map', '2:a:0',
                '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '18',
                '-g', (string) round(2 * $fps), '-keyint_min', (string) round(2 * $fps), '-sc_threshold', '0',
                '-c:a', 'aac', '-b:a', '128k', '-f', 'hls', '-hls_time', '2', '-hls_list_size', '0',
                '-hls_segment_filename', $original.'/segment_%06d.ts', '-y', $original.'/index.m3u8']);
            $this->runProcess(['ffmpeg', '-hide_banner', '-loglevel', 'error', '-i', $original.'/index.m3u8',
                '-map', '0:v:0', '-map', '0:a:0', '-vf', 'scale=160:90',
                '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '28',
                '-g', (string) round(3 * $fps), '-keyint_min', (string) round(3 * $fps), '-sc_threshold', '0',
                '-c:a', 'copy', '-f', 'hls', '-hls_time', '2', '-hls_list_size', '0',
                '-hls_segment_filename', $proxy.'/segment_%06d.ts', '-y', $proxy.'/index.m3u8']);

            $originalPlaylist = $this->prepareActivePlaylist($original.'/index.m3u8');
            $proxyPlaylist = $this->prepareActivePlaylist($proxy.'/index.m3u8');
            $this->assertStringNotContainsString('#EXT-X-ENDLIST', $proxyPlaylist);
            $this->assertStringContainsString('#EXT-X-DISCONTINUITY', $proxyPlaylist);
            $this->assertStringContainsString('#EXT-X-DISCONTINUITY', $originalPlaylist);
            $this->assertStringContainsString('#EXT-X-PROGRAM-DATE-TIME:2026-12-17T12:00:00', $proxyPlaylist);
            $this->assertTrue(File::exists($proxy.'/segment_000000.ts'));

            $output = $root.'/clip.mp4';
            app(OriginalDvrClipExporter::class)->export($original.'/index.m3u8', 1.24, 3.24, $fps, $output);

            File::put($original.'/index.m3u8', rtrim($originalPlaylist)."\n#EXT-X-ENDLIST\n");
            File::put($proxy.'/index.m3u8', rtrim($proxyPlaylist)."\n#EXT-X-ENDLIST\n");
            $sourceFrames = $this->frameHashes($original.'/index.m3u8');
            $clipFrames = $this->frameHashes($output);
            $this->assertNotEmpty($clipFrames);
            $first = array_search($clipFrames[0], $sourceFrames, true);
            $last = array_search($clipFrames[array_key_last($clipFrames)], $sourceFrames, true);
            $this->assertIsInt($first);
            $this->assertIsInt($last);
            $this->assertLessThanOrEqual(1, abs($first - (int) ceil(1.24 * $fps)), 'IN deviation must stay within one source frame.');
            $this->assertLessThanOrEqual(1, abs($last - ((int) ceil(3.24 * $fps) - 1)), 'OUT deviation must stay within one source frame.');

            $streams = json_decode($this->runProcess(['ffprobe', '-v', 'error', '-show_entries', 'stream=codec_type,width,height', '-of', 'json', $output]), true, flags: JSON_THROW_ON_ERROR)['streams'];
            $this->assertCount(2, array_filter($streams, fn (array $stream): bool => $stream['codec_type'] === 'audio'));
            $this->assertSame(320, $streams[0]['width']);
            $this->assertSame(180, $streams[0]['height']);
            $originalKeyframes = $this->keyframeTimes($original.'/index.m3u8');
            $proxyKeyframes = $this->keyframeTimes($proxy.'/index.m3u8');
            $this->assertGreaterThan(0.5, abs($originalKeyframes[1] - $proxyKeyframes[1]));

            $exactOutput = $root.'/frame-indexed-clip.mp4';
            $firstFrame = (int) ceil(1.24 * $fps);
            $endFrame = (int) ceil(3.24 * $fps);
            $filter = "[0:v:0]trim=start_frame={$firstFrame}:end_frame={$endFrame},setpts=PTS-STARTPTS[v];"
                .'[0:a:0]atrim=start_sample=59520:end_sample=155520,asetpts=PTS-STARTPTS[a0];'
                .'[0:a:1]atrim=start_sample=59520:end_sample=155520,asetpts=PTS-STARTPTS[a1]';
            $this->runProcess(['ffmpeg', '-hide_banner', '-loglevel', 'error', '-i', $original.'/index.m3u8',
                '-filter_complex', $filter, '-map', '[v]', '-map', '[a0]', '-map', '[a1]',
                '-c:v', 'libx264', '-preset', 'ultrafast', '-qp', '0', '-pix_fmt', 'yuv420p',
                '-c:a', 'aac', '-b:a', '128k', '-y', $exactOutput]);
            $exactFrames = $this->frameHashes($exactOutput);
            $this->assertSame($firstFrame, array_search($exactFrames[0], $sourceFrames, true));
            $this->assertSame($endFrame - 1, array_search($exactFrames[array_key_last($exactFrames)], $sourceFrames, true));
        } finally {
            File::deleteDirectory($root);
        }
    }

    /** @param list<string> $arguments */
    private function runProcess(array $arguments): string
    {
        $process = new Process($arguments);
        $process->setTimeout(180);
        $process->mustRun();

        return $process->getOutput();
    }

    /** @return list<string> */
    private function frameHashes(string $source): array
    {
        $output = $this->runProcess(['ffmpeg', '-v', 'error', '-i', $source, '-map', '0:v:0', '-f', 'framemd5', '-']);
        $hashes = [];
        foreach (explode("\n", $output) as $line) {
            if ($line !== '' && ! str_starts_with($line, '#')) {
                $hashes[] = trim(explode(',', $line)[5]);
            }
        }

        return $hashes;
    }

    private function prepareActivePlaylist(string $path): string
    {
        $lines = explode("\n", File::get($path));
        $output = [];
        $offset = 0.0;
        foreach ($lines as $line) {
            if ($line === '#EXT-X-ENDLIST') {
                continue;
            }
            if (preg_match('/^#EXTINF:([0-9.]+)/', $line, $matches)) {
                $output[] = $line;
                $output[] = '#EXT-X-PROGRAM-DATE-TIME:'.CarbonImmutable::parse('2026-12-17T12:00:00Z')->addMilliseconds((int) round($offset * 1000))->toIso8601String();
                $offset += (float) $matches[1];

                continue;
            }
            $output[] = $line;
            if ($line === 'segment_000000.ts') {
                $output[] = '#EXT-X-DISCONTINUITY';
            }
        }
        $playlist = implode("\n", $output);
        File::put($path, $playlist);

        return $playlist;
    }

    /** @return list<float> */
    private function keyframeTimes(string $source): array
    {
        $output = $this->runProcess(['ffprobe', '-v', 'error', '-select_streams', 'v:0', '-show_frames', '-show_entries', 'frame=key_frame,best_effort_timestamp_time', '-of', 'json', $source]);
        $frames = json_decode($output, true, flags: JSON_THROW_ON_ERROR)['frames'];

        return array_values(array_map(
            fn (array $frame): float => (float) $frame['best_effort_timestamp_time'],
            array_filter($frames, fn (array $frame): bool => ($frame['key_frame'] ?? 0) === 1),
        ));
    }
}

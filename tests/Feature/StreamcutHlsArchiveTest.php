<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class StreamcutHlsArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_match_dvr_playlist_can_be_archived(): void
    {
        Storage::fake('local');
        config()->set('services.streamcut.preview_base_url', 'https://cliperquick.com/live-preview');
        $sourceName = 'full-archive-test-'.Str::random(8);
        $source = public_path('live-preview/'.$sourceName);
        File::ensureDirectoryExists($source);
        $start = CarbonImmutable::parse('2026-11-01T17:53:16+00:00');
        File::put($source.'/segment_0.ts', 'segment');
        File::put($source.'/full-index.m3u8', implode("\n", [
            '#EXTM3U',
            '#EXT-X-TARGETDURATION:2',
            '#EXT-X-PROGRAM-DATE-TIME:'.$start->toIso8601String(),
            '#EXTINF:2.000,',
            'segment_0.ts',
        ])."\n");

        try {
            $event = Event::factory()->create([
                'stream_url' => 'https://cliperquick.com/live-preview/'.$sourceName.'/full-index.m3u8',
            ]);

            $saved = app(ClipArchiveService::class)->archiveHlsInterval(
                $event, $start->addMilliseconds(100), $start->addSeconds(1)
            );

            $this->assertTrue(Storage::disk('local')->exists($saved['path']));
            $this->assertTrue(Storage::disk('local')->exists(dirname($saved['path']).'/segment-00000.ts'));
        } finally {
            File::deleteDirectory($source);
        }
    }

    public function test_hls_segments_are_copied_for_later_playback_without_creating_mp4(): void
    {
        Storage::fake('local');
        $sourceName = 'archive-test-'.Str::random(8);
        $source = public_path('live-preview/'.$sourceName);
        File::ensureDirectoryExists($source);
        $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:2'];
        $start = CarbonImmutable::parse('2026-11-01T17:53:16+00:00');
        for ($index = 0; $index < 4; $index++) {
            $name = "segment_{$index}.ts";
            $lines[] = '#EXT-X-PROGRAM-DATE-TIME:'.$start->addSeconds($index * 2)->toIso8601String();
            $lines[] = '#EXTINF:2.000,';
            $lines[] = $name.'?v=testrevision';
            File::put($source.'/'.$name, "segment {$index}");
        }
        File::put($source.'/index.m3u8', implode("\n", $lines)."\n");

        try {
            $event = Event::factory()->create(['stream_url' => 'http://127.0.0.1:8000/live-preview/'.$sourceName.'/index.m3u8']);
            $archive = app(ClipArchiveService::class);
            $saved = $archive->archiveHlsInterval(
                $event,
                CarbonImmutable::parse('2026-11-01T17:53:19.686+00:00'),
                CarbonImmutable::parse('2026-11-01T17:53:21.166+00:00')
            );

            $this->assertStringEndsWith('/index.m3u8', $saved['path']);
            $this->assertTrue(Storage::disk('local')->exists($saved['path']));
            $this->assertTrue(Storage::disk('local')->exists(dirname($saved['path']).'/segment-00000.ts'));
            $this->assertTrue(Storage::disk('local')->exists(dirname($saved['path']).'/segment-00001.ts'));
            $this->assertFalse(Storage::disk('local')->exists(dirname($saved['path']).'/segment-00002.ts'));
            $this->assertStringContainsString('#EXT-X-ENDLIST', Storage::disk('local')->get($saved['path']));
            $this->assertSame(2, $saved['cut_in']);
            $this->assertSame(3, $saved['cut_out']);
            $this->assertCount(4, Storage::disk('local')->allFiles(dirname($saved['path'])));

            File::deleteDirectory($source);
            $this->assertTrue(Storage::disk('local')->exists($saved['path']));

            $archive->deleteArchivedMedia($saved['path']);
            $this->assertFalse(Storage::disk('local')->exists($saved['path']));

            $this->expectException(ClipArchiveException::class);
            $archive->archiveHlsInterval(
                $event,
                CarbonImmutable::parse('2026-11-01T17:53:19.686+00:00'),
                CarbonImmutable::parse('2026-11-01T17:53:25.000+00:00')
            );
        } finally {
            File::deleteDirectory($source);
        }
    }

    public function test_approval_can_export_mp4_from_saved_hls_segments(): void
    {
        Storage::fake('local');
        Http::fake(['*' => Http::response(['data' => []])]);
        $sourceName = 'export-test-'.Str::random(8);
        $source = public_path('live-preview/'.$sourceName);
        File::ensureDirectoryExists($source);
        $start = CarbonImmutable::parse('2026-11-01T17:53:16+00:00');
        $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:2'];

        try {
            for ($index = 0; $index < 2; $index++) {
                $name = "segment_{$index}.ts";
                $process = new Process([
                    'ffmpeg', '-hide_banner', '-loglevel', 'error', '-f', 'lavfi',
                    '-i', 'color=c=blue:s=160x90:r=10', '-t', '2', '-c:v', 'libx264',
                    '-pix_fmt', 'yuv420p', '-f', 'mpegts', '-y', $source.'/'.$name,
                ]);
                $process->mustRun();
                $lines[] = '#EXT-X-PROGRAM-DATE-TIME:'.$start->addSeconds($index * 2)->toIso8601String();
                $lines[] = '#EXTINF:2.000,';
                $lines[] = $name;
            }
            File::put($source.'/index.m3u8', implode("\n", $lines)."\n");
            $event = Event::factory()->create([
                'stream_url' => 'http://127.0.0.1:8000/live-preview/'.$sourceName.'/index.m3u8',
                'fine_cut_before_seconds' => 1,
                'fine_cut_after_seconds' => 1,
            ]);
            $archive = app(ClipArchiveService::class);
            $saved = $archive->archiveHlsInterval($event, $start->addSeconds(0.5), $start->addSeconds(3.5));
            $context = $archive->archiveHlsInterval($event, $start->addSeconds(0.5), $start->addSeconds(3.5));
            $clip = Clip::factory()->for($event)->create([
                'status' => ClipStatus::Pending,
                'team_name' => $event->home_team,
                'video_path' => $saved['path'],
                'context_video_path' => $context['path'],
                'context_cut_in_seconds' => 1,
                'context_cut_out_seconds' => 3,
                'context_after_seconds' => 1,
            ]);
            $this->assertTrue(Storage::disk('local')->exists($clip->posterPath()));
            $this->get(route('operator.clips.poster', $clip))->assertRedirect('/login');
            $this->get(route('operator.clips.video.hls', [$clip, 'index.m3u8']))->assertRedirect('/login');
            $this->actingAs(User::factory()->create(['role' => 'operator', 'allowed_event_id' => $event->id]))
                ->get(route('operator.clips.poster', $clip))
                ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->get(route('operator.clips.video.hls', [$clip, 'index.m3u8']))
                ->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');
            $this->get(route('operator.clips.video.hls', [$clip, 'segment-00000.ts']))
                ->assertOk()->assertHeader('Content-Type', 'video/mp2t');
            $this->get(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $clip->id]))
                ->assertOk()
                ->assertSee('src="'.route('operator.clips.poster', $clip).'"', false)
                ->assertSee('data-hls-url="'.route('operator.clips.context.hls', [$clip, 'index.m3u8']).'"', false);
            $this->patch(route('operator.clips.update', $clip), [
                'decision' => 'approve', 'type' => $clip->type->value,
                'team_name' => $event->home_team, 'rating' => 5,
                'cut_in_seconds' => 1, 'cut_out_seconds' => 3,
            ])->assertRedirect();

            $clip->refresh();
            $this->assertSame(ClipStatus::Approved, $clip->status);
            $this->assertStringEndsWith('.mp4', $clip->video_path);
            $this->assertTrue(Storage::disk('local')->exists($clip->video_path));
            $this->assertGreaterThan(0, Storage::disk('local')->size($clip->video_path));
            $this->assertTrue(Storage::disk('local')->exists($clip->posterPath()));
            $this->assertFalse(Storage::disk('local')->exists($saved['path']));
            $this->assertTrue(Storage::disk('local')->exists($context['path']));
        } finally {
            File::deleteDirectory($source);
        }
    }
}

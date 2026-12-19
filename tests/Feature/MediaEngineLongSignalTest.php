<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\MediaEngine\ChannelReservationService;
use App\Services\MediaEngine\MockMediaEngineClient;
use App\Services\MediaEngine\OriginalDvrClipExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MediaEngineLongSignalTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconnect_resets_real_video_pts_in_both_sources(): void
    {
        $root = $this->fixture();
        $metadata = json_decode(File::get($root.'/fixture.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach (['original', 'proxy'] as $source) {
            $reset = $metadata[$source]['reset_segment'];
            $before = $this->firstVideoPts($root.'/'.$source.'/'.sprintf('segment_%06d.ts', $reset - 1));
            $after = $this->firstVideoPts($root.'/'.$source.'/'.sprintf('segment_%06d.ts', $reset));
            $this->assertGreaterThan(65, $before);
            $this->assertLessThan(5, $after);
            $this->assertStringContainsString('#EXT-X-DISCONTINUITY', File::get($root.'/'.$source.'/index.m3u8'));
        }
    }

    public function test_export_crosses_reconnect_and_preserves_two_synchronized_audio_tracks(): void
    {
        $root = $this->fixture();
        $output = $root.'/reconnect-clip.mp4';

        try {
            app(OriginalDvrClipExporter::class)->export($root.'/original/index.m3u8', 65, 75, 50, $output);
            $probe = new Process(['ffprobe', '-v', 'error', '-show_entries', 'stream=codec_type,start_time,duration,nb_frames', '-show_entries', 'format=duration', '-of', 'json', $output]);
            $probe->mustRun();
            $data = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $streams = $data['streams'];
            $video = array_values(array_filter($streams, fn (array $stream): bool => $stream['codec_type'] === 'video'));
            $audio = array_values(array_filter($streams, fn (array $stream): bool => $stream['codec_type'] === 'audio'));

            $this->assertCount(1, $video);
            $this->assertCount(2, $audio);
            $this->assertEqualsWithDelta(10, (float) $data['format']['duration'], 0.1);
            $this->assertEqualsWithDelta(500, (int) $video[0]['nb_frames'], 2);
            foreach ($audio as $track) {
                $this->assertEqualsWithDelta((float) $video[0]['start_time'], (float) $track['start_time'], 0.05);
                $this->assertEqualsWithDelta((float) $video[0]['duration'], (float) $track['duration'], 0.1);
            }
        } finally {
            File::delete($output);
        }
    }

    public function test_match_a_releases_channel_for_b_without_losing_a_recording(): void
    {
        $first = Event::factory()->create();
        $second = Event::factory()->create();
        $client = new MockMediaEngineClient;
        $reservations = new ChannelReservationService;
        $client->completeOperation($client->startChannel('channel-a', 'start-channel', '1')->id);

        $assignmentA = $reservations->reserve($first->id, 'channel-a');
        $startA = $client->startRecording('channel-a', (string) $first->id, 'start-recording-a');
        $sessionA = $reservations->attachRecording($assignmentA, $startA->sessionId, $startA->id);
        $client->completeOperation($startA->id);
        $client->completeOperation($client->stopRecording($sessionA->external_session_id, 'stop-recording-a')->id);
        $reservations->release($assignmentA);

        $assignmentB = $reservations->reserve($second->id, 'channel-a');
        $startB = $client->startRecording('channel-a', (string) $second->id, 'start-recording-b');
        $sessionB = $reservations->attachRecording($assignmentB, $startB->sessionId, $startB->id);
        $client->completeOperation($startB->id);

        $this->assertNotSame($sessionA->external_session_id, $sessionB->external_session_id);
        $this->assertSame('completed', $client->recording($sessionA->external_session_id)['state']);
        $this->assertSame('recording', $client->recording($sessionB->external_session_id)['state']);
        $this->assertStringContainsString($sessionA->external_session_id, $client->dvrUrl($sessionA->external_session_id, 'proxy'));
        $this->assertSame($first->id, $sessionA->fresh()->assignment->event_id);
        $this->assertSame($second->id, $sessionB->fresh()->assignment->event_id);
    }

    private function fixture(): string
    {
        $root = getenv('MEDIA_ENGINE_LONG_FIXTURE') ?: storage_path('app/media-engine-validation-004');
        if (! File::exists($root.'/fixture.json')) {
            $this->markTestSkipped('Generate the long Media Engine fixture first.');
        }

        return $root;
    }

    private function firstVideoPts(string $segment): float
    {
        $probe = new Process(['ffprobe', '-v', 'error', '-select_streams', 'v:0', '-read_intervals', '%+#1', '-show_packets', '-show_entries', 'packet=pts_time', '-of', 'json', $segment]);
        $probe->mustRun();
        $packets = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR)['packets'];

        return (float) $packets[0]['pts_time'];
    }
}

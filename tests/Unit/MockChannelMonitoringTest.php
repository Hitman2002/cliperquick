<?php

namespace Tests\Unit;

use App\Services\MediaEngine\MockMediaEngineClient;
use PHPUnit\Framework\TestCase;

class MockChannelMonitoringTest extends TestCase
{
    public function test_ten_stable_channels_expose_unavailable_telemetry(): void
    {
        $channels = (new MockMediaEngineClient)->monitoringChannels();

        $this->assertCount(10, $channels);
        $this->assertSame(array_map(fn (string $letter): string => 'channel-'.$letter, range('a', 'j')), array_column($channels, 'id'));
        $this->assertSame(['online', 'offline', 'waiting', 'reconnecting', 'error'], array_column(array_slice($channels, 0, 5), 'signal_state'));
        foreach ($channels as $channel) {
            foreach (['bitrate_kbps', 'fps', 'resolution', 'audio_channels', 'audio_levels', 'rtt_ms', 'packet_loss_percent'] as $metric) {
                $this->assertNull($channel[$metric]);
            }
        }
    }

    public function test_reconnect_proxy_restart_and_new_recording_preserve_correct_identities(): void
    {
        $client = new MockMediaEngineClient;
        $client->setSignalState('channel-a', 'reconnecting');
        $start = $client->startChannel('channel-a', 'start', '1');
        $client->completeOperation($start->id);
        $first = $client->startRecording('channel-a', 'event-1', 'record-1');
        $client->completeOperation($first->id);
        $client->setProxyAvailability('channel-a', true, true);
        $before = $client->monitoringChannels()[0];

        $client->restartProxyGeneration('channel-a');
        $after = $client->monitoringChannels()[0];

        $this->assertSame('reconnecting', $after['signal_state']);
        $this->assertSame($first->sessionId, $after['recording_session_id']);
        $this->assertSame($before['original_timeline_id'], $after['original_timeline_id']);
        $this->assertNotSame($before['proxy_generation_id'], $after['proxy_generation_id']);
        $this->assertTrue($after['proxy_live_available']);
        $this->assertTrue($after['proxy_dvr_available']);

        $stop = $client->stopRecording($first->sessionId, 'stop-1');
        $client->completeOperation($stop->id);
        $second = $client->startRecording('channel-a', 'event-2', 'record-2');
        $client->completeOperation($second->id);
        $changed = $client->monitoringChannels()[0];

        $this->assertNotSame($first->sessionId, $changed['recording_session_id']);
        $this->assertNotSame($after['original_timeline_id'], $changed['original_timeline_id']);
        $this->assertSame('event-2', $client->recording($second->sessionId)['event_id']);
    }

    public function test_proxy_restart_without_recording_fails(): void
    {
        $this->expectException(\RuntimeException::class);
        (new MockMediaEngineClient)->restartProxyGeneration('channel-b');
    }

    public function test_late_stop_for_old_session_preserves_new_session(): void
    {
        $client = new MockMediaEngineClient;
        $start = $client->startChannel('channel-a', 'start', '1');
        $client->completeOperation($start->id);
        $old = $client->startRecording('channel-a', 'event-a', 'record-a');
        $client->completeOperation($old->id);
        $firstStop = $client->stopRecording($old->sessionId, 'stop-a-1');
        $lateStop = $client->stopRecording($old->sessionId, 'stop-a-2');
        $client->completeOperation($firstStop->id);
        $new = $client->startRecording('channel-a', 'event-b', 'record-b');
        $client->completeOperation($new->id);
        $before = $client->monitoringChannels()[0];

        $client->completeOperation($lateStop->id);
        $after = $client->monitoringChannels()[0];

        $this->assertSame('recording', $after['recording_state']);
        $this->assertSame($new->sessionId, $after['recording_session_id']);
        $this->assertSame($before['original_timeline_id'], $after['original_timeline_id']);
        $this->assertSame($before['proxy_generation_id'], $after['proxy_generation_id']);
    }

    public function test_failed_start_clears_session_identity_and_allows_retry(): void
    {
        $client = new MockMediaEngineClient;
        $start = $client->startChannel('channel-a', 'start', '1');
        $client->completeOperation($start->id);
        $failed = $client->startRecording('channel-a', 'event-a', 'failed-record');

        $client->completeOperation($failed->id, false);
        $snapshot = $client->monitoringChannels()[0];

        $this->assertSame('failed', $snapshot['recording_state']);
        $this->assertNull($snapshot['recording_session_id']);
        $this->assertNull($snapshot['original_timeline_id']);
        $this->assertFalse($snapshot['proxy_dvr_available']);

        $retry = $client->startRecording('channel-a', 'event-a', 'retry-record');
        $client->completeOperation($retry->id);
        $this->assertSame($retry->sessionId, $client->monitoringChannels()[0]['recording_session_id']);
    }
}

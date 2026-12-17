<?php

namespace Tests\Unit;

use App\Services\MediaEngine\MockMediaEngineClient;
use PHPUnit\Framework\TestCase;

class MediaEngineClientTest extends TestCase
{
    public function test_operations_remain_accepted_until_explicit_completion(): void
    {
        $client = new MockMediaEngineClient;
        $start = $client->startChannel('channel-a', 'start-a', '1');

        $this->assertSame('accepted', $start->state);
        $this->assertSame('idle', $client->channel('channel-a')['state']);
        $this->assertSame($start->id, $client->startChannel('channel-a', 'start-a', '1')->id);

        $client->completeOperation($start->id);
        $this->assertSame('running', $client->channel('channel-a')['state']);

        $recording = $client->startRecording('channel-a', 'event-12', 'record-a');
        $this->assertSame('accepted', $client->recording($recording->sessionId)['state']);
        $this->assertSame($recording->sessionId, $client->startRecording('channel-a', 'event-12', 'record-a')->sessionId);
        $client->completeOperation($recording->id);
        $this->assertSame('recording', $client->recording($recording->sessionId)['state']);
        $this->assertStringContainsString($recording->sessionId, $client->dvrUrl($recording->sessionId, 'proxy'));

        $stop = $client->stopRecording($recording->sessionId, 'stop-a');
        $client->completeOperation($stop->id);
        $this->assertSame('completed', $client->recording($recording->sessionId)['state']);
    }

    public function test_unavailable_service_and_conflicting_idempotency_key_fail(): void
    {
        $client = new MockMediaEngineClient;
        $client->startChannel('channel-a', 'same-key', '1');

        try {
            $client->stopChannel('channel-a', 'same-key');
            $this->fail('Expected a conflicting idempotency key to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Idempotency', $exception->getMessage());
        }

        $client->setAvailable(false);
        $this->assertFalse($client->health()['healthy']);
        $this->expectException(\RuntimeException::class);
        $client->channels();
    }
}

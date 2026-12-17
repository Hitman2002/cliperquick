<?php

namespace App\Services\MediaEngine;

final class MockMediaEngineClient implements MediaEngineClientInterface
{
    /** @var array<string, array{id: string, state: string, revision: string}> */
    private array $channels = [];

    /** @var array<string, array{session_id: string, channel_id: string, event_id: string, state: string}> */
    private array $recordings = [];

    /** @var array<string, MediaEngineOperation> */
    private array $operations = [];

    /** @var array<string, array{fingerprint: string, operation_id: string}> */
    private array $requests = [];

    /** @var array<string, string> */
    private array $actions = [];

    private bool $available = true;

    public function __construct()
    {
        foreach (['channel-a', 'channel-b'] as $channelId) {
            $this->channels[$channelId] = ['id' => $channelId, 'state' => 'idle', 'revision' => '1'];
        }
    }

    public function setAvailable(bool $available): void
    {
        $this->available = $available;
    }

    public function channels(): array
    {
        $this->assertAvailable();

        return array_values($this->channels);
    }

    public function channel(string $channelId): array
    {
        $this->assertAvailable();

        return $this->channels[$channelId] ?? throw new \InvalidArgumentException('Unknown channel.');
    }

    public function health(): array
    {
        return ['state' => $this->available ? 'healthy' : 'unavailable', 'healthy' => $this->available];
    }

    public function startChannel(string $channelId, string $idempotencyKey, string $expectedRevision): MediaEngineOperation
    {
        $channel = $this->channel($channelId);
        if ($channel['revision'] !== $expectedRevision) {
            throw new \RuntimeException('Channel revision changed.');
        }

        return $this->accept('start-channel', $channelId, null, $idempotencyKey, $expectedRevision);
    }

    public function stopChannel(string $channelId, string $idempotencyKey): MediaEngineOperation
    {
        $this->channel($channelId);

        return $this->accept('stop-channel', $channelId, null, $idempotencyKey);
    }

    public function restartChannel(string $channelId, string $idempotencyKey): MediaEngineOperation
    {
        $this->channel($channelId);

        return $this->accept('restart-channel', $channelId, null, $idempotencyKey);
    }

    public function startRecording(string $channelId, string $eventId, string $idempotencyKey): MediaEngineOperation
    {
        $this->channel($channelId);
        if ($this->channels[$channelId]['state'] !== 'running') {
            throw new \RuntimeException('Channel is not running.');
        }

        if (isset($this->requests[$idempotencyKey])) {
            return $this->accept('start-recording', $channelId, $eventId, $idempotencyKey);
        }

        foreach ($this->recordings as $recording) {
            if ($recording['channel_id'] === $channelId && in_array($recording['state'], ['accepted', 'recording'], true)) {
                throw new \RuntimeException('Channel already has an active recording.');
            }
        }

        $operation = $this->accept('start-recording', $channelId, $eventId, $idempotencyKey);
        $this->recordings[$operation->sessionId] = [
            'session_id' => $operation->sessionId,
            'channel_id' => $channelId,
            'event_id' => $eventId,
            'state' => 'accepted',
        ];

        return $operation;
    }

    public function stopRecording(string $sessionId, string $idempotencyKey): MediaEngineOperation
    {
        $recording = $this->recording($sessionId);

        return $this->accept('stop-recording', $recording['channel_id'], $sessionId, $idempotencyKey);
    }

    public function operation(string $operationId): MediaEngineOperation
    {
        $this->assertAvailable();

        return $this->operations[$operationId] ?? throw new \InvalidArgumentException('Unknown operation.');
    }

    public function recording(string $sessionId): array
    {
        $this->assertAvailable();

        return $this->recordings[$sessionId] ?? throw new \InvalidArgumentException('Unknown recording.');
    }

    public function liveUrl(string $channelId, string $source): string
    {
        $this->channel($channelId);
        $this->assertSource($source);

        return 'https://media-engine.invalid/mock/channels/'.rawurlencode($channelId).'/'.$source.'/index.m3u8';
    }

    public function dvrUrl(string $sessionId, string $source): string
    {
        $this->recording($sessionId);
        $this->assertSource($source);

        return 'https://media-engine.invalid/mock/sessions/'.rawurlencode($sessionId).'/'.$source.'/index.m3u8';
    }

    public function completeOperation(string $operationId, bool $successful = true): MediaEngineOperation
    {
        $operation = $this->operation($operationId);
        if ($operation->state !== 'accepted') {
            return $operation;
        }

        $action = $this->actions[$operationId];
        $state = $successful ? 'succeeded' : 'failed';
        $result = new MediaEngineOperation($operationId, $state, $operation->channelId, $operation->sessionId, $successful ? null : 'Mock operation failed.');
        $this->operations[$operationId] = $result;

        if ($successful && $action === 'start-channel') {
            $this->channels[$operation->channelId]['state'] = 'running';
        } elseif ($successful && $action === 'stop-channel') {
            $this->channels[$operation->channelId]['state'] = 'idle';
        } elseif ($successful && $action === 'restart-channel') {
            $this->channels[$operation->channelId]['state'] = 'running';
        } elseif ($action === 'start-recording') {
            $this->recordings[$operation->sessionId]['state'] = $successful ? 'recording' : 'failed';
        } elseif ($successful && $action === 'stop-recording') {
            $this->recordings[$operation->sessionId]['state'] = 'completed';
        }

        return $result;
    }

    private function accept(string $action, string $channelId, ?string $subject, string $idempotencyKey, string $revision = ''): MediaEngineOperation
    {
        $this->assertAvailable();
        if ($idempotencyKey === '') {
            throw new \InvalidArgumentException('Idempotency key is required.');
        }

        $fingerprint = implode('|', [$action, $channelId, $subject, $revision]);
        if (isset($this->requests[$idempotencyKey])) {
            $request = $this->requests[$idempotencyKey];
            if ($request['fingerprint'] !== $fingerprint) {
                throw new \RuntimeException('Idempotency key reused for a different request.');
            }

            return $this->operations[$request['operation_id']];
        }

        $operationId = 'mock-operation-'.(count($this->operations) + 1);
        $sessionId = $action === 'start-recording' ? 'mock-session-'.(count($this->recordings) + 1) : ($action === 'stop-recording' ? $subject : null);
        $operation = new MediaEngineOperation($operationId, 'accepted', $channelId, $sessionId);
        $this->operations[$operationId] = $operation;
        $this->requests[$idempotencyKey] = ['fingerprint' => $fingerprint, 'operation_id' => $operationId];
        $this->actions[$operationId] = $action;

        return $operation;
    }

    private function assertAvailable(): void
    {
        if (! $this->available) {
            throw new \RuntimeException('Media Engine is unavailable.');
        }
    }

    private function assertSource(string $source): void
    {
        if (! in_array($source, ['proxy', 'original'], true)) {
            throw new \InvalidArgumentException('Unknown media source.');
        }
    }
}

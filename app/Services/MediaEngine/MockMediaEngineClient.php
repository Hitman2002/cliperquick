<?php

namespace App\Services\MediaEngine;

final class MockMediaEngineClient implements ChannelMonitoringSource, MediaEngineClientInterface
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

    /** @var array<string, array<string, mixed>> */
    private array $monitoring = [];

    private int $mockRevision = 0;

    private int $mockClockTick = 0;

    public function __construct()
    {
        foreach (range('a', 'j') as $index => $letter) {
            $channelId = 'channel-'.$letter;
            $this->channels[$channelId] = ['id' => $channelId, 'state' => 'idle', 'revision' => '1'];
            $this->monitoring[$channelId] = [
                'id' => $channelId,
                'name' => 'Mock Channel '.($index + 1),
                'signal_state' => ['online', 'offline', 'waiting', 'reconnecting', 'error'][$index % 5],
                'recording_state' => 'inactive',
                'recording_session_id' => null,
                'recording_event_id' => null,
                'original_timeline_id' => null,
                'proxy_generation_id' => null,
                'proxy_live_available' => false,
                'proxy_dvr_available' => false,
                'bitrate_kbps' => null,
                'fps' => null,
                'resolution' => null,
                'audio_channels' => null,
                'audio_levels' => null,
                'rtt_ms' => null,
                'packet_loss_percent' => null,
                'warnings' => [],
                'updated_at' => null,
            ];
        }
    }

    /** @return array<string, mixed> */
    public function exportState(): array
    {
        return [
            'schema_version' => 1,
            'channels' => $this->channels,
            'recordings' => $this->recordings,
            'operations' => array_map(fn (MediaEngineOperation $operation): array => [
                'id' => $operation->id,
                'state' => $operation->state,
                'channel_id' => $operation->channelId,
                'session_id' => $operation->sessionId,
                'error' => $operation->error,
            ], $this->operations),
            'requests' => $this->requests,
            'actions' => $this->actions,
            'available' => $this->available,
            'monitoring' => $this->monitoring,
            'mock_revision' => $this->mockRevision,
            'mock_clock_tick' => $this->mockClockTick,
        ];
    }

    /** @param array<string, mixed> $state */
    public function restoreState(array $state): void
    {
        if (($state['schema_version'] ?? null) !== 1 || count($state['channels'] ?? []) !== 10) {
            throw new \RuntimeException('Mock Media Engine state is invalid.');
        }

        $this->channels = $state['channels'];
        $this->recordings = $state['recordings'];
        $this->operations = array_map(fn (array $operation): MediaEngineOperation => new MediaEngineOperation(
            $operation['id'], $operation['state'], $operation['channel_id'], $operation['session_id'], $operation['error'],
        ), $state['operations']);
        $this->requests = $state['requests'];
        $this->actions = $state['actions'];
        $this->available = $state['available'];
        $this->monitoring = $state['monitoring'];
        $this->mockRevision = $state['mock_revision'];
        $this->mockClockTick = $state['mock_clock_tick'];
    }

    /** @return list<array<string, mixed>> */
    public function monitoringChannels(): array
    {
        $this->assertAvailable();

        return array_values($this->monitoring);
    }

    public function setSignalState(string $channelId, string $state): void
    {
        $this->channel($channelId);
        if (! in_array($state, ['online', 'offline', 'waiting', 'reconnecting', 'error'], true)) {
            throw new \InvalidArgumentException('Unknown signal state.');
        }

        $this->monitoring[$channelId]['signal_state'] = $state;
        $this->touchMonitoring($channelId);
    }

    public function setProxyAvailability(string $channelId, bool $live, bool $dvr): void
    {
        $this->channel($channelId);
        $this->monitoring[$channelId]['proxy_live_available'] = $live;
        $this->monitoring[$channelId]['proxy_dvr_available'] = $dvr;
        $this->touchMonitoring($channelId);
    }

    public function restartProxyGeneration(string $channelId): void
    {
        $this->channel($channelId);
        $sessionId = $this->monitoring[$channelId]['recording_session_id'];
        if ($sessionId === null) {
            throw new \RuntimeException('No recording session for proxy restart.');
        }

        $this->monitoring[$channelId]['proxy_generation_id'] = 'mock-proxy-generation-'.$sessionId.'-'.(++$this->mockRevision);
        $this->touchMonitoring($channelId);
    }

    private function touchMonitoring(string $channelId): void
    {
        $this->monitoring[$channelId]['updated_at'] = (new \DateTimeImmutable('2026-12-17T12:00:00Z'))
            ->modify('+'.(++$this->mockClockTick).' seconds')
            ->format('Y-m-d\TH:i:s\Z');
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
        $this->monitoring[$channelId]['recording_state'] = 'accepted';
        $this->monitoring[$channelId]['recording_session_id'] = $operation->sessionId;
        $this->monitoring[$channelId]['recording_event_id'] = $eventId;
        $this->monitoring[$channelId]['original_timeline_id'] = 'mock-original-'.$operation->sessionId;
        $this->monitoring[$channelId]['proxy_generation_id'] = 'mock-proxy-generation-'.$operation->sessionId.'-'.(++$this->mockRevision);
        $this->touchMonitoring($channelId);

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
            if ($this->monitoring[$operation->channelId]['recording_session_id'] === $operation->sessionId) {
                $this->monitoring[$operation->channelId]['recording_state'] = $successful ? 'recording' : 'failed';
                if (! $successful) {
                    $this->clearMonitoringSession($operation->channelId);
                }
                $this->touchMonitoring($operation->channelId);
            }
        } elseif ($successful && $action === 'stop-recording') {
            $this->recordings[$operation->sessionId]['state'] = 'completed';
            if ($this->monitoring[$operation->channelId]['recording_session_id'] === $operation->sessionId) {
                $this->monitoring[$operation->channelId]['recording_state'] = 'inactive';
                $this->clearMonitoringSession($operation->channelId);
                $this->touchMonitoring($operation->channelId);
            }
        }

        return $result;
    }

    private function clearMonitoringSession(string $channelId): void
    {
        $this->monitoring[$channelId]['recording_session_id'] = null;
        $this->monitoring[$channelId]['recording_event_id'] = null;
        $this->monitoring[$channelId]['original_timeline_id'] = null;
        $this->monitoring[$channelId]['proxy_generation_id'] = null;
        $this->monitoring[$channelId]['proxy_live_available'] = false;
        $this->monitoring[$channelId]['proxy_dvr_available'] = false;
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

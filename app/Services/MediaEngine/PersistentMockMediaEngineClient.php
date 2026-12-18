<?php

namespace App\Services\MediaEngine;

final class PersistentMockMediaEngineClient implements ChannelMonitoringSource, MediaEngineClientInterface
{
    public function __construct(private readonly MockMediaEngineStateStore $store) {}

    public function channels(): array
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): array => $client->channels());
    }

    public function channel(string $channelId): array
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): array => $client->channel($channelId));
    }

    public function health(): array
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): array => $client->health());
    }

    public function startChannel(string $channelId, string $idempotencyKey, string $expectedRevision): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->startChannel($channelId, $idempotencyKey, $expectedRevision));
    }

    public function stopChannel(string $channelId, string $idempotencyKey): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->stopChannel($channelId, $idempotencyKey));
    }

    public function restartChannel(string $channelId, string $idempotencyKey): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->restartChannel($channelId, $idempotencyKey));
    }

    public function startRecording(string $channelId, string $eventId, string $idempotencyKey): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->startRecording($channelId, $eventId, $idempotencyKey));
    }

    public function stopRecording(string $sessionId, string $idempotencyKey): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->stopRecording($sessionId, $idempotencyKey));
    }

    public function operation(string $operationId): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->operation($operationId));
    }

    public function recording(string $sessionId): array
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): array => $client->recording($sessionId));
    }

    public function liveUrl(string $channelId, string $source): string
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): string => $client->liveUrl($channelId, $source));
    }

    public function dvrUrl(string $sessionId, string $source): string
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): string => $client->dvrUrl($sessionId, $source));
    }

    public function monitoringChannels(): array
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): array => $client->monitoringChannels());
    }

    public function completeOperation(string $operationId, bool $successful = true): MediaEngineOperation
    {
        return $this->store->execute(fn (MockMediaEngineClient $client): MediaEngineOperation => $client->completeOperation($operationId, $successful));
    }

    public function setAvailable(bool $available): void
    {
        $this->store->execute(function (MockMediaEngineClient $client) use ($available): void {
            $client->setAvailable($available);
        });
    }

    public function setSignalState(string $channelId, string $state): void
    {
        $this->store->execute(function (MockMediaEngineClient $client) use ($channelId, $state): void {
            $client->setSignalState($channelId, $state);
        });
    }

    public function setProxyAvailability(string $channelId, bool $live, bool $dvr): void
    {
        $this->store->execute(function (MockMediaEngineClient $client) use ($channelId, $live, $dvr): void {
            $client->setProxyAvailability($channelId, $live, $dvr);
        });
    }

    public function restartProxyGeneration(string $channelId): void
    {
        $this->store->execute(function (MockMediaEngineClient $client) use ($channelId): void {
            $client->restartProxyGeneration($channelId);
        });
    }

    public function resetScenario(): void
    {
        $this->store->reset();
    }
}

<?php

namespace App\Services\MediaEngine;

interface MediaEngineClientInterface
{
    /** @return list<array{id: string, state: string, revision: string}> */
    public function channels(): array;

    /** @return array{id: string, state: string, revision: string} */
    public function channel(string $channelId): array;

    /** @return array{state: string, healthy: bool} */
    public function health(): array;

    public function startChannel(string $channelId, string $idempotencyKey, string $expectedRevision): MediaEngineOperation;

    public function stopChannel(string $channelId, string $idempotencyKey): MediaEngineOperation;

    public function restartChannel(string $channelId, string $idempotencyKey): MediaEngineOperation;

    public function startRecording(string $channelId, string $eventId, string $idempotencyKey): MediaEngineOperation;

    public function stopRecording(string $sessionId, string $idempotencyKey): MediaEngineOperation;

    public function operation(string $operationId): MediaEngineOperation;

    /** @return array{session_id: string, channel_id: string, event_id: string, state: string} */
    public function recording(string $sessionId): array;

    public function liveUrl(string $channelId, string $source): string;

    public function dvrUrl(string $sessionId, string $source): string;
}

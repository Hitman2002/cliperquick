<?php

namespace App\Services\MediaEngine;

final readonly class MediaEngineOperation
{
    public function __construct(
        public string $id,
        public string $state,
        public ?string $channelId = null,
        public ?string $sessionId = null,
        public ?string $error = null,
    ) {}
}

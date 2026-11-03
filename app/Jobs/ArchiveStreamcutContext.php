<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Services\StreamcutContextService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ArchiveStreamcutContext implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public array $backoff = [5, 10, 20, 30, 45];

    public int $timeout = 300;

    public function __construct(public readonly int $clipId) {}

    public function handle(StreamcutContextService $context): void
    {
        $clip = Clip::find($this->clipId);
        if ($clip) {
            $context->ensure($clip);
        }
    }
}

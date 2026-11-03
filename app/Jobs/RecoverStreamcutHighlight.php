<?php

namespace App\Jobs;

use App\Services\StreamcutCallbackService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecoverStreamcutHighlight implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout = 300;

    public int $uniqueFor;

    public function __construct(public readonly int $highlightId)
    {
        $dvrSeconds = (int) config('streamcut.dvr_window_minutes') * 60;
        $this->tries = max(3, (int) ceil($dvrSeconds / 20));
        $this->uniqueFor = $dvrSeconds + 60;
    }

    public function uniqueId(): string
    {
        return (string) $this->highlightId;
    }

    public function handle(StreamcutCallbackService $receiver): void
    {
        if (! $receiver->recover($this->highlightId)) {
            $this->release(20);
        }
    }
}

<?php

namespace App\Jobs;

use App\Services\ClipArchiveService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeleteReplacedClipMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [30, 120, 300, 900];

    public function __construct(public readonly ?string $videoPath, public readonly ?string $contextPath)
    {
        $this->onConnection('clip_processing')->onQueue('clips');
    }

    public function handle(ClipArchiveService $archive): void
    {
        $archive->deleteArchivedMedia($this->videoPath);
        if ($this->contextPath !== $this->videoPath) {
            $archive->deleteArchivedMedia($this->contextPath);
        }
    }
}

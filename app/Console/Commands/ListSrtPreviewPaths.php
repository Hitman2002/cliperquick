<?php

namespace App\Console\Commands;

use App\EventStatus;
use App\Models\Event;
use Illuminate\Console\Command;

class ListSrtPreviewPaths extends Command
{
    protected $signature = 'streamcut:preview-paths';

    protected $description = 'Prikaži SRT putanje čiji eventi trenutno mogu da se gledaju';

    public function handle(): int
    {
        $paths = Event::query()
            ->whereNotNull('streamcut_stream_id')
            ->whereNotNull('streamcut_source_path')
            ->where('status', '!=', EventStatus::Finished->value)
            ->where('kickoff_at', '>=', now()->subHours(6))
            ->distinct()
            ->orderBy('streamcut_source_path')
            ->pluck('streamcut_source_path')
            ->filter(fn ($path) => is_string($path) && preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/', $path))
            ->values()
            ->all();

        $this->line(json_encode($paths, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}

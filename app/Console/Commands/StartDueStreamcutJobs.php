<?php

namespace App\Console\Commands;

use App\EventStatus;
use App\Models\Event;
use App\Services\StreamcutJobStarter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class StartDueStreamcutJobs extends Command
{
    protected $signature = 'streamcut:start-due';

    protected $description = 'Pokreni Streamcut posao kada nastupi zakazano vreme eventa';

    public function handle(StreamcutJobStarter $starter): int
    {
        $started = 0;

        Event::query()
            ->where('kickoff_at', '<=', now())
            ->where('status', '!=', EventStatus::Finished->value)
            ->whereNotNull('streamcut_source_path')
            ->whereNotNull('streamcut_sport_event_id')
            ->whereNull('streamcut_started_at')
            ->where(function ($query) {
                $query->whereNull('streamcut_start_attempted_at')
                    ->orWhere('streamcut_start_attempted_at', '<=', now()->subMinute());
            })
            ->chunkById(50, function ($events) use ($starter, &$started): void {
                foreach ($events as $event) {
                    $lock = Cache::lock('streamcut.start.'.$event->id, 30);
                    if (! $lock->get()) {
                        continue;
                    }

                    try {
                        $event->refresh();
                        if ($event->streamcut_started_at === null && $starter->start($event)) {
                            $started++;
                        }
                    } finally {
                        $lock->release();
                    }
                }
            });

        $this->info("Pokrenuto Streamcut poslova: {$started}");

        return self::SUCCESS;
    }
}

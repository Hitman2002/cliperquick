<?php

namespace App\Console\Commands;

use App\Services\SrtPortAutoRelease;
use Illuminate\Console\Command;

class AutoReleaseSrtPorts extends Command
{
    protected $signature = 'streamcut:auto-release-ports {--dry-run : Prikaži šta bi se završilo i oslobodilo bez izmene}';

    protected $description = 'Završi sačuvan DVR i oslobodi SRT port po završetku meča i nestanku signala';

    public function handle(SrtPortAutoRelease $autoRelease): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $autoRelease->run($dryRun);
        if ($dryRun) {
            $this->line('DVR za završetak: '.(implode(', ', $result['recording_ports']) ?: 'nema'));
            $this->line('Portovi za oslobađanje: '.(implode(', ', $result['released_ports']) ?: 'nema'));
        } else {
            $this->info("Zaustavljeno DVR snimanja: {$result['recordings_stopped']}; oslobođeno portova: {$result['ports_released']}");
        }

        return self::SUCCESS;
    }
}

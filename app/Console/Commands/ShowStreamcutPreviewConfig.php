<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ShowStreamcutPreviewConfig extends Command
{
    protected $signature = 'streamcut:preview-config';

    protected $description = 'Prikaži podešavanja HLS pregleda za lokalne konvertere';

    public function handle(): int
    {
        $this->line(json_encode([
            'dvr_window_minutes' => config('streamcut.dvr_window_minutes'),
            'hls_list_size' => config('streamcut.hls_list_size'),
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}

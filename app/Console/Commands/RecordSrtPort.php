<?php

namespace App\Console\Commands;

use App\Services\SrtDvrManager;
use App\Services\SrtPortMonitor;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class RecordSrtPort extends Command
{
    protected $signature = 'streamcut:record-port {port : Poznati SRT UDP port}';

    protected $description = 'Čuvaj neprekidni HLS arhiv izabranog SRT porta';

    public function handle(SrtDvrManager $dvr): int
    {
        $port = (int) $this->argument('port');
        if (! isset(SrtPortMonitor::FEEDS[$port])) {
            $this->error('Nepoznat SRT port.');

            return self::FAILURE;
        }

        $session = $dvr->activeSession($port);
        $stream = $dvr->streamForPort($port);
        if ($session === null || $stream === null) {
            $this->warn('Nema aktivnog arhiva ili povezanog SRT streama.');

            return self::SUCCESS;
        }

        $directory = storage_path('app/private/srt-archives/'.$port.'/'.$session['id']);
        $sourceUrl = getenv('SRT_DVR_SOURCE_URL');
        $process = new Process([
            'ffmpeg', '-hide_banner', '-loglevel', 'error',
            '-probesize', '32768', '-analyzeduration', '1000000',
            '-i', is_string($sourceUrl) && str_starts_with($sourceUrl, 'srt://') ? $sourceUrl : $stream->url,
            '-map', '0:v:0', '-map', '0:a?', '-c:v', 'copy', '-c:a', 'copy',
            '-f', 'hls', '-hls_time', '2', '-hls_list_size', '0',
            '-hls_start_number_source', 'epoch',
            '-hls_flags', 'program_date_time+append_list+discont_start+omit_endlist',
            '-hls_segment_filename', $directory.'/segment_%06d.ts',
            $directory.'/index.m3u8',
        ], base_path());
        $process->setTimeout(null);
        $process->run();

        return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
    }
}

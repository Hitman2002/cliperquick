<?php

namespace App\Console\Commands;

use App\Models\Stream;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class PreviewSrtStream extends Command
{
    private const STALL_SECONDS = 30;

    protected $signature = 'streamcut:preview-stream {stream : ID sačuvanog SRT streama}';

    protected $description = 'Pretvori izabrani SRT stream u lokalni HLS pregled';

    public function handle(): int
    {
        $stream = Stream::query()->find($this->argument('stream'));
        $path = $stream?->srtPath();
        if (! $stream || $stream->protocol !== 'srt' || ! $path) {
            $this->error('Izabrani stream nema ispravnu SRT putanju.');

            return self::FAILURE;
        }

        $directory = public_path('live-preview/'.$path);
        File::ensureDirectoryExists($directory);
        $playlist = $directory.DIRECTORY_SEPARATOR.'index.m3u8';
        $segmentPattern = $directory.DIRECTORY_SEPARATOR.'segment_%06d.ts';
        $this->info('HLS pregled: '.$stream->localHlsPreviewUrl($path));

        while (true) {
            File::delete($playlist);
            $process = new Process([
                'ffmpeg', '-hide_banner', '-loglevel', 'error',
                '-i', $stream->url,
                '-map', '0:v:0', '-map', '0:a?',
                '-c:v', 'copy', '-c:a', 'aac', '-b:a', '128k',
                '-f', 'hls', '-hls_time', '2', '-hls_list_size', (string) config('streamcut.hls_list_size'),
                '-hls_start_number_source', 'epoch',
                '-hls_flags', 'delete_segments+program_date_time+discont_start+omit_endlist',
                '-hls_segment_filename', $segmentPattern,
                $playlist,
            ]);
            $process->setTimeout(null);
            $process->start();

            clearstatcache(true, $playlist);
            $lastModified = is_file($playlist) ? filemtime($playlist) : false;
            $lastProgress = time();
            while ($process->isRunning()) {
                sleep(2);
                clearstatcache(true, $playlist);
                $modified = is_file($playlist) ? filemtime($playlist) : false;
                if ($modified !== false && $modified !== $lastModified) {
                    $lastModified = $modified;
                    $lastProgress = time();
                }

                if (time() - $lastProgress >= self::STALL_SECONDS) {
                    $this->warn('HLS lista se ne ažurira već '.self::STALL_SECONDS.' sekundi. Ponovo povezujem SRT.');
                    $process->stop(3);
                    break;
                }
            }

            $error = trim($process->getErrorOutput());
            if ($error !== '') {
                $this->warn(mb_substr($error, -500));
            }

            $this->warn('SRT prenos je prekinut. Ponavljam povezivanje za 5 sekundi.');
            sleep(5);
        }
    }
}

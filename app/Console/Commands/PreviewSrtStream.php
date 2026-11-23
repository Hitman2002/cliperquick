<?php

namespace App\Console\Commands;

use App\Models\Stream;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class PreviewSrtStream extends Command
{
    private const STALL_SECONDS = 30;

    protected $signature = 'streamcut:preview-stream {stream : ID sačuvanog SRT streama} {--low-bandwidth : Kodiraj HLS pregled u 720p sa manjim protokom} {--full-match-dvr : Čuvaj sve HLS segmente do kraja prenosa}';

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
        $lowBandwidth = (bool) $this->option('low-bandwidth');
        $fullMatchDvr = (bool) $this->option('full-match-dvr');
        $hlsListSize = $fullMatchDvr ? '0' : (string) config('streamcut.hls_list_size');
        $hlsFlags = ($fullMatchDvr ? '' : 'delete_segments+').'program_date_time+append_list+discont_start+omit_endlist';
        $videoOptions = $lowBandwidth
            ? ['-vf', 'scale=-2:720', '-c:v', 'h264_nvenc', '-preset', 'p4', '-pix_fmt', 'yuv420p', '-b:v', '3500k', '-maxrate', '3500k', '-bufsize', '7000k', '-g', '100', '-sc_threshold', '0']
            : ['-c:v', 'copy'];
        $originalOptions = [];
        if ($lowBandwidth) {
            $originalDirectory = storage_path('app/private/stream-originals/'.$path);
            File::ensureDirectoryExists($originalDirectory);
            $originalOptions = [
                '-map', '0:v:0', '-map', '0:a?', '-c:v', 'copy', '-c:a', 'copy',
                '-f', 'hls', '-hls_time', '2', '-hls_list_size', $hlsListSize,
                '-hls_start_number_source', 'epoch',
                '-hls_flags', $hlsFlags,
                '-hls_segment_filename', $originalDirectory.DIRECTORY_SEPARATOR.'segment_%06d.ts',
                $originalDirectory.DIRECTORY_SEPARATOR.'index.m3u8',
            ];
        }
        $this->info('HLS pregled: '.$stream->localHlsPreviewUrl($path));

        while (true) {
            $process = new Process([
                'ffmpeg', '-hide_banner', '-loglevel', 'error',
                '-i', $stream->url,
                ...$originalOptions,
                '-map', '0:v:0', '-map', '0:a?',
                ...$videoOptions, '-c:a', 'copy',
                '-f', 'hls', '-hls_time', '2', '-hls_list_size', $hlsListSize,
                '-hls_start_number_source', 'epoch',
                '-hls_flags', $hlsFlags,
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

<?php

namespace App\Services;

use App\Models\Event;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Symfony\Component\Process\Process;
use Throwable;

class StreamcutStreamClock
{
    public function secondsAt(Event $event, CarbonImmutable $frameUtc): float
    {
        $path = $event->streamcut_source_path;
        if (! is_string($path) || ! preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/', $path)) {
            throw new InvalidArgumentException('SRT izvor ovog eventa nije podešen.');
        }
        if (parse_url((string) $event->stream_url, PHP_URL_PATH) !== '/live-preview/'.$path.'/index.m3u8') {
            throw new InvalidArgumentException('Prikazani HLS nije povezan sa SRT izvorom koji obrađuje Streamcut.');
        }

        $directory = public_path('live-preview/'.$path);
        $playlist = $directory.'/index.m3u8';
        $content = is_file($playlist) ? file_get_contents($playlist) : false;
        if (! is_string($content)) {
            throw new InvalidArgumentException('HLS pregled strima trenutno nije dostupan.');
        }

        $startUtc = null;
        $duration = null;
        $target = $frameUtc->getTimestampMs() / 1000;
        foreach (preg_split('/\r?\n/', $content) as $line) {
            if (str_starts_with($line, '#EXT-X-PROGRAM-DATE-TIME:')) {
                try {
                    $startUtc = CarbonImmutable::parse(substr($line, 25))->getTimestampMs() / 1000;
                } catch (Throwable) {
                    $startUtc = null;
                }
            } elseif (preg_match('/^#EXTINF:([0-9.]+)/', $line, $matches)) {
                $duration = (float) $matches[1];
            } elseif ($line !== '' && $line[0] !== '#' && $startUtc !== null && $duration !== null) {
                if ($target >= $startUtc && $target < $startUtc + $duration) {
                    if (! preg_match('/^[A-Za-z0-9_.-]+\.ts$/', $line)) {
                        break;
                    }

                    $segment = $directory.'/'.$line;
                    if (! is_file($segment)) {
                        break;
                    }

                    try {
                        $probe = new Process(['ffprobe', '-v', 'error', '-show_entries', 'format=start_time', '-of', 'default=noprint_wrappers=1:nokey=1', $segment]);
                        $probe->setTimeout(5);
                        $probe->run();
                        $seconds = trim($probe->getOutput());
                        if ($probe->isSuccessful() && is_numeric($seconds) && (float) $seconds >= 0) {
                            return round((float) $seconds + $target - $startUtc, 3);
                        }
                    } catch (Throwable) {
                        break;
                    }

                    break;
                }

                $startUtc = null;
                $duration = null;
            }
        }

        throw new InvalidArgumentException('Izabrani kadar više nije u dostupnom DVR prozoru strima.');
    }
}

<?php

namespace App\Services;

use App\Exceptions\MimirSegmentException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

class MimirSegmentDownloader
{
    /** @param array<int, array{id: int, url: string, path: string}> $segments
     * @return array<int, array{duration: float, start_time: float}>
     */
    public function downloadMany(array $segments): array
    {
        foreach ($segments as $segment) {
            $this->validateUrl($segment['url']);
        }

        try {
            $responses = Http::pool(function (Pool $pool) use ($segments): void {
                foreach ($segments as $segment) {
                    $pool->as((string) $segment['id'])->connectTimeout(5)->timeout(20)->withOptions([
                        'sink' => $segment['path'],
                        'allow_redirects' => false,
                        'progress' => static function (int $total, int $downloaded): void {
                            if ($total > 16_000_000 || $downloaded > 16_000_000) {
                                throw new MimirSegmentException('TS segment je prevelik.');
                            }
                        },
                    ])->get($segment['url']);
                }
            });

            $timings = [];
            foreach ($segments as $segment) {
                $path = $segment['path'];
                if (! ($responses[$segment['id']] ?? null)?->successful()
                    || ! File::exists($path) || File::size($path) === 0) {
                    throw new MimirSegmentException('TS segment nije dostupan.');
                }

                $timings[$segment['id']] = $this->probe($path);
            }

            return $timings;
        } catch (MimirSegmentException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new MimirSegmentException('TS paket nije mogao da se preuzme ili proveri.', previous: $exception);
        }
    }

    /** @return array{duration: float, start_time: float} */
    public function probe(string $path): array
    {
        $probe = new Process([
            'ffprobe', '-v', 'error', '-select_streams', 'v:0', '-read_intervals', '%+#1',
            '-show_entries', 'format=duration:packet=pts_time', '-of', 'json', $path,
        ]);
        $probe->setTimeout(10);
        $probe->run();
        $result = json_decode($probe->getOutput(), true) ?: [];
        $duration = (float) ($result['format']['duration'] ?? 0);
        $startTime = (float) ($result['packets'][0]['pts_time'] ?? -1);
        if (! $probe->isSuccessful() || $duration <= 0 || $duration > 6 || $startTime < 0) {
            throw new MimirSegmentException('TS segment nema ispravan video ili trajanje do 6 sekundi.');
        }

        return ['duration' => $duration, 'start_time' => $startTime];
    }

    private function validateUrl(string $url): void
    {
        $parts = parse_url($url);
        $hosts = config('services.mimir.segment_hosts', []);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || ! in_array(strtolower((string) ($parts['host'] ?? '')), $hosts, true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! str_ends_with(strtolower((string) ($parts['path'] ?? '')), '.ts')) {
            throw new MimirSegmentException('TS URL nije na dozvoljenom HTTPS izvoru.');
        }
    }
}

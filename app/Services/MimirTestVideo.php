<?php

namespace App\Services;

use App\ClipType;
use Illuminate\Support\Facades\Process;
use Random\Randomizer;
use RuntimeException;
use Throwable;

class MimirTestVideo
{
    public function __construct(private readonly Randomizer $randomizer = new Randomizer) {}

    public function durationMilliseconds(string $url): int
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || ! in_array(strtolower((string) ($parts['host'] ?? '')), config('services.mimir.mp4_hosts', []), true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! str_ends_with(strtolower((string) ($parts['path'] ?? '')), '.mp4')) {
            throw new RuntimeException('MP4 izvor nije na dozvoljenom HTTPS domenu.');
        }

        try {
            $result = Process::timeout(20)->run([
                'ffprobe', '-v', 'error', '-rw_timeout', '10000000',
                '-protocol_whitelist', 'https,tls,tcp', '-format_whitelist', 'mov',
                '-show_entries', 'format=duration:stream=codec_type', '-of', 'json', $url,
            ]);
        } catch (Throwable $exception) {
            throw new RuntimeException('Merenje videa je prekinuto. Proverite dostupnost MP4 izvora i ffprobe.', previous: $exception);
        }
        $metadata = json_decode($result->output(), true);
        $seconds = $metadata['format']['duration'] ?? null;
        if (! $result->successful() || ! is_numeric($seconds) || ! is_finite((float) $seconds)
            || (float) $seconds < 0.06 || (float) $seconds >= PHP_INT_MAX / 1000
            || ! in_array('video', array_column($metadata['streams'] ?? [], 'codec_type'), true)) {
            throw new RuntimeException('Nije moguće izmeriti trajanje MP4 videa ili je video prekratak za 20 događaja.');
        }

        return (int) floor((float) $seconds * 1000);
    }

    /** @return array<int, array{payload: array{id: string, start: int, end: int, hl_name: string, hl_type: string}, sent: bool, error: ?string}> */
    public function highlights(string $mimirId, int $durationMilliseconds): array
    {
        if ($durationMilliseconds < 60) {
            throw new RuntimeException('Video je prekratak za 20 događaja.');
        }

        $highlights = [];
        $types = array_slice($this->randomizer->shuffleArray(ClipType::forMimirTest()), 0, 20);
        foreach ($types as $index => $type) {
            $slotStart = intdiv($index * $durationMilliseconds, 20);
            $slotEnd = intdiv(($index + 1) * $durationMilliseconds, 20);
            $margin = max(1, intdiv($slotEnd - $slotStart, 10));
            $maximumLength = min(12000, $slotEnd - $slotStart - 2 * $margin);
            $minimumLength = min(3000, max(1, intdiv($maximumLength, 2)));
            $length = $this->randomizer->getInt($minimumLength, $maximumLength);
            $start = $this->randomizer->getInt($slotStart + $margin, $slotEnd - $margin - $length);

            $highlights[] = [
                'payload' => [
                    'id' => $mimirId,
                    'start' => $start,
                    'end' => $start + $length,
                    'hl_name' => 'TEST '.$type->value,
                    'hl_type' => $type->value,
                ],
                'sent' => false,
                'error' => null,
            ];
        }

        return $highlights;
    }
}

<?php

namespace App\Services;

use App\Sport;
use RuntimeException;
use Symfony\Component\Process\Process;

class ScoreboardClockOcr
{
    public function read(string $imagePath, Sport $sport): ?int
    {
        $process = new Process([
            config('services.scoreboard_ocr.python'),
            base_path('scripts/scoreboard_ocr.py'),
            $imagePath,
            config('services.scoreboard_ocr.models'),
        ], base_path());
        $process->setTimeout(30);
        $process->run();

        if ($process->getExitCode() === 2) {
            return null;
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException('GPU OCR nije dostupan: '.$process->getErrorOutput());
        }

        if (! preg_match('/(?<!\d)(\d{1,3}):(\d{2})(?!\d)/', $process->getOutput(), $matches)) {
            return null;
        }

        $minutes = (int) $matches[1];
        $seconds = (int) $matches[2];
        if ($seconds > 59 || $minutes > ($sport === Sport::Football ? 130 : 20)) {
            return null;
        }

        return $minutes * 60 + $seconds;
    }
}

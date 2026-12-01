<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\ScoreboardClockOcr;
use App\Sport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class ScoreboardSyncController extends Controller
{
    public function __invoke(Request $request, Event $event, ScoreboardClockOcr $ocr): JsonResponse
    {
        $data = $request->validate([
            'frame_utc' => ['required', 'date'],
            'frame_top' => ['required', 'image', 'mimes:jpg,jpeg', 'max:512', 'dimensions:max_width=1000,max_height=500'],
            'frame_bottom' => ['nullable', 'image', 'mimes:jpg,jpeg', 'max:512', 'dimensions:max_width=1000,max_height=500'],
        ]);

        if (blank($event->stream_url)) {
            throw ValidationException::withMessages(['frame_utc' => 'Prenos nije povezan sa događajem.']);
        }

        $frames = $event->sport === Sport::Basketball
            ? array_filter([$data['frame_bottom'] ?? null, $data['frame_top']])
            : [$data['frame_top']];

        try {
            $seconds = null;
            foreach ($frames as $frame) {
                $seconds = $ocr->read($frame->getRealPath(), $event->sport);
                if ($seconds !== null) {
                    break;
                }
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['frame_top' => 'OCR trenutno nije dostupan. Pokušajte ponovo kasnije.']);
        }

        if ($seconds === null) {
            throw ValidationException::withMessages(['frame_top' => 'Sat na semaforu nije prepoznat. Izaberite kadar gde je jasno vidljiv.']);
        }

        $frameUtc = CarbonImmutable::parse($data['frame_utc'])->utc();
        $event->update([
            'scoreboard_sync_frame_utc' => $frameUtc,
            'scoreboard_sync_seconds' => $seconds,
        ]);

        return response()->json([
            'frame_utc' => $frameUtc->toIso8601String(),
            'seconds' => $seconds,
            'clock' => sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60),
        ]);
    }
}

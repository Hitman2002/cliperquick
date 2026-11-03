<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\StreamcutStreamClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class StreamcutKickoffController extends Controller
{
    public function __invoke(Request $request, Event $event, StreamcutStreamClock $clock): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'integer', Rule::in([1, 2])],
            'sec' => ['required_without:frame_utc', 'numeric', 'between:0,999999.999'],
            'frame_utc' => ['required_without:sec', 'date'],
        ]);

        $period = (int) $data['period'];
        $column = "streamcut_kickoff_{$period}_sec";
        $lock = Cache::lock("streamcut.kickoff.{$event->id}.{$period}", 20);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['period' => 'Početak poluvremena se već šalje. Pokušajte ponovo.']);
        }

        try {
            $event->refresh();
            if (! $event->streamcut_start_job_id) {
                throw ValidationException::withMessages(['period' => 'Streamcut posao još nije pokrenut.']);
            }
            if ($event->{$column} !== null) {
                throw ValidationException::withMessages(['period' => 'Početak ovog poluvremena je već poslat.']);
            }
            if ($period === 2 && $event->streamcut_kickoff_1_sec === null) {
                throw ValidationException::withMessages(['period' => 'Prvo pošaljite početak prvog poluvremena.']);
            }

            try {
                $seconds = isset($data['frame_utc'])
                    ? $clock->secondsAt($event, CarbonImmutable::parse($data['frame_utc'])->utc())
                    : (float) $data['sec'];
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['frame_utc' => $exception->getMessage()]);
            }
            if ($seconds < 0 || $seconds > 999999.999) {
                throw ValidationException::withMessages(['frame_utc' => 'Vreme kadra nije ispravno.']);
            }

            $baseUrl = config('services.streamcut.engine_base_url');
            $token = config('services.streamcut.engine_token');
            if (blank($baseUrl) || blank($token)) {
                throw ValidationException::withMessages(['period' => 'Streamcut API nije podešen.']);
            }

            try {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->connectTimeout(3)
                    ->timeout(10)
                    ->post(rtrim($baseUrl, '/').'/jobs/'.$event->streamcut_start_job_id.'/kickoff', [
                        'period' => $period,
                        'sec' => $seconds,
                    ]);
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['period' => 'Veza sa Streamcut API-jem nije uspela.']);
            }

            if (! $response->successful()) {
                throw ValidationException::withMessages(['period' => 'Streamcut API je vratio HTTP '.$response->status().'.']);
            }

            $event->update([$column => $seconds]);

            $message = "Početak {$period}. poluvremena je poslat.";

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'period' => $period, 'sec' => $seconds])
                : back()->with('status', $message);
        } finally {
            $lock->release();
        }
    }
}

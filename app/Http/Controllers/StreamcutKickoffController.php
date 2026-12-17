<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StreamcutKickoffController extends Controller
{
    public function __invoke(Request $request, Event $event): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'integer', Rule::in([1, 2])],
            'sec' => ['required_without:frame_utc', 'numeric', 'between:0,999999.999'],
            'frame_utc' => ['required_without:sec', 'date', 'regex:/(?:Z|[+-]\d{2}:\d{2})$/i'],
        ]);

        $period = (int) $data['period'];
        $column = "streamcut_kickoff_{$period}_sec";
        $utcColumn = "streamcut_kickoff_{$period}_utc";
        $lock = Cache::lock("streamcut.kickoff.{$event->id}.{$period}", 20);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['period' => 'Početak poluvremena se već šalje. Pokušajte ponovo.']);
        }

        try {
            $event->refresh();
            if (! $event->streamcut_start_job_id) {
                throw ValidationException::withMessages(['period' => 'Streamcut posao još nije pokrenut.']);
            }
            if ($event->{$column} !== null || $event->{$utcColumn} !== null) {
                throw ValidationException::withMessages(['period' => 'Početak ovog poluvremena je već poslat.']);
            }
            if ($period === 2 && $event->streamcut_kickoff_1_sec === null && $event->streamcut_kickoff_1_utc === null) {
                throw ValidationException::withMessages(['period' => 'Prvo pošaljite početak prvog poluvremena.']);
            }

            $frameUtc = isset($data['frame_utc'])
                ? CarbonImmutable::parse($data['frame_utc'])->utc()->format('Y-m-d\TH:i:s.v\Z')
                : null;
            $seconds = $frameUtc === null ? (float) $data['sec'] : null;
            $payload = ['period' => $period] + ($frameUtc !== null ? ['utc' => $frameUtc] : ['sec' => $seconds]);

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
                    ->post(rtrim($baseUrl, '/').'/jobs/'.$event->streamcut_start_job_id.'/kickoff', $payload);
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['period' => 'Veza sa Streamcut API-jem nije uspela.']);
            }

            if (! $response->successful()) {
                throw ValidationException::withMessages(['period' => 'Streamcut API je vratio HTTP '.$response->status().'.']);
            }

            $event->update([$frameUtc !== null ? $utcColumn : $column => $frameUtc ?? $seconds]);

            $message = "Početak {$period}. poluvremena je poslat.";

            return $request->expectsJson()
                ? response()->json(['message' => $message] + $payload)
                : back()->with('status', $message);
        } finally {
            $lock->release();
        }
    }
}

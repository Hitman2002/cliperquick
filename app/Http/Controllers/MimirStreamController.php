<?php

namespace App\Http\Controllers;

use App\Exceptions\MimirSegmentException;
use App\Models\MimirStream;
use App\Services\MimirSegmentPlaylist;
use App\Services\MimirTestMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use JsonException;

class MimirStreamController extends Controller
{
    public function __invoke(Request $request, MimirSegmentPlaylist $playlist, MimirTestMode $testMode): JsonResponse
    {
        $body = $request->getContent();

        if (strlen($body) > 1_000_000) {
            return response()->json(['message' => 'JSON je prevelik.'], 413);
        }

        Log::channel('mimir_stream')->info('mimir_stream.received', [
            'body' => $body,
            'ip' => $request->ip(),
        ]);

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            Log::warning('mimir_stream.invalid_json', ['body' => $body]);

            return response()->json(['message' => 'Neispravan JSON.'], 400);
        }

        if (! is_array($payload) || array_is_list($payload)) {
            return response()->json(['message' => 'Očekuje se JSON objekat.'], 400);
        }

        if (($payload['URL'] ?? null) === '') {
            $payload['URL'] = null;
        }
        if (($payload['event_start'] ?? null) === '') {
            $payload['event_start'] = null;
        }

        $validator = Validator::make($payload, [
            'ID' => ['required', function (string $attribute, mixed $value, $fail): void {
                if (! is_string($value) && ! is_int($value)) {
                    $fail('Polje ID mora biti tekst ili broj.');
                }
            }],
            'URL' => ['present', 'nullable', 'string', 'url', 'max:2048'],
            'Segments' => ['present', 'array'],
            'event_start' => ['nullable', 'date_format:Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Neispravan Mimir stream payload.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $segments = [];
        $hasTs = false;
        foreach ($payload['Segments'] as $segment) {
            $url = is_array($segment) ? ($segment['url'] ?? $segment['urlsegment'] ?? null) : null;
            $path = is_string($url) ? parse_url($url, PHP_URL_PATH) : null;
            if (is_string($path) && str_ends_with(strtolower($path), '.ts')) {
                $hasTs = true;
            }
        }
        if ($hasTs) {
            foreach ($payload['Segments'] as $segment) {
                $id = is_array($segment) ? ($segment['id'] ?? $segment['segmentid'] ?? null) : null;
                $url = is_array($segment) ? ($segment['url'] ?? $segment['urlsegment'] ?? null) : null;
                if ((! is_int($id) && (! is_string($id) || ! ctype_digit($id)))
                    || strlen((string) $id) > 9 || (int) $id < 0
                    || ! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
                    || ! str_ends_with(strtolower((string) parse_url($url, PHP_URL_PATH)), '.ts')) {
                    return response()->json(['message' => 'Svaki TS segment mora imati brojčani id i .ts URL.'], 422);
                }
                $segments[] = ['id' => (int) $id, 'url' => $url];
            }
        }

        $recordingId = (string) $payload['ID'];
        $isFinished = in_array(strtolower((string) ($payload['status'] ?? '')), ['completed', 'complete', 'finished', 'done', 'final'], true);
        $existing = MimirStream::query()->where('mimir_id', $recordingId)->first();
        $eventStart = filled($payload['event_start'] ?? null)
            ? CarbonImmutable::parse($payload['event_start'])->utc()->format('Y-m-d\TH:i:s.v\Z')
            : $existing?->event_start;
        if ($existing?->event_start !== null && $eventStart !== $existing->event_start) {
            return response()->json(['message' => 'event_start se razlikuje od UTC početka koji je već sačuvan za ovaj ID.'], 409);
        }
        $result = null;
        if ($hasTs || (($isFinished || $eventStart !== null) && $existing?->playlist_url)) {
            try {
                $result = $playlist->ingest(
                    $recordingId, $segments, $isFinished, $eventStart,
                );
            } catch (MimirSegmentException $exception) {
                Log::warning('mimir_stream.segment_rejected', ['id' => $recordingId, 'reason' => $exception->getMessage()]);

                return response()->json(['message' => $exception->getMessage()], 422);
            }
        }

        $recording = $existing ?? new MimirStream(['mimir_id' => $recordingId]);
        if ($payload['URL'] !== null || ! $recording->exists) {
            $recording->url = $payload['URL'];
        }
        if ($result !== null) {
            $recording->playlist_url = $result['playlist_url'];
        }
        if ($eventStart !== null) {
            $recording->event_start = $eventStart;
        }
        $recording->save();

        $testMode->enqueue($recording, $payload['URL']);
        Log::channel('mimir_stream')->info('mimir_stream.accepted', [
            'id' => $recordingId,
            'http_status' => 202,
            'segment_count' => count($segments),
        ]);

        return response()->json(['received' => true, 'ID' => $payload['ID']] + ($result ?? []), 202);
    }
}

<?php

namespace App\Http\Controllers;

use App\Exceptions\StreamcutConflictException;
use App\Models\Event;
use App\Services\StreamcutCallbackService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use JsonException;
use Throwable;

class StreamcutCallbackController extends Controller
{
    public function __invoke(Request $request, Event $event, StreamcutCallbackService $receiver): JsonResponse
    {
        $secret = config('services.streamcut.callback_secret');
        if (! is_string($secret) || strlen($secret) < 32) {
            return response()->json(['message' => 'Callback nije podešen.'], 503);
        }

        $body = $request->getContent();
        if (strlen($body) > 2_000_000) {
            return response()->json(['message' => 'Callback je prevelik.'], 413);
        }

        $timestamp = $request->header('X-Streamcut-Timestamp');
        $signature = $request->header('X-Streamcut-Signature');
        $delivery = $request->header('X-Streamcut-Delivery');
        if (! is_string($timestamp) || ! ctype_digit($timestamp)
            || abs(time() - (int) $timestamp) > 300
            || ! is_string($signature) || ! preg_match('/^sha256=[0-9a-f]{64}$/i', $signature)
            || ! is_string($delivery) || ! preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $delivery)
            || ! hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret), strtolower($signature))) {
            return response()->json(['message' => 'Nevažeći callback potpis.'], 401);
        }

        $logId = DB::table('streamcut_callback_logs')->insertGetId([
            'event_id' => $event->id,
            'delivery_id' => $delivery,
            'event_name' => substr((string) $request->header('X-Streamcut-Event'), 0, 255),
            'payload' => $body,
            'received_at' => now(),
        ]);

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->respond($logId, ['message' => 'Neispravan JSON.'], 400);
        }
        if (! is_array($payload) || array_is_list($payload)) {
            return $this->respond($logId, ['message' => 'Neispravan JSON objekat.'], 400);
        }

        DB::table('streamcut_callback_logs')->where('id', $logId)->update([
            'job_id' => is_string($payload['jobId'] ?? null) && strlen($payload['jobId']) <= 16 ? $payload['jobId'] : null,
            'seq' => is_int($payload['seq'] ?? null) && $payload['seq'] >= 0 ? $payload['seq'] : null,
        ]);

        $validator = Validator::make($payload, [
            'event' => ['required', 'string', Rule::in(['job.stage', 'highlights.provisional', 'highlights.final', 'highlights.replaced', 'job.done', 'job.failed'])],
            'jobId' => ['required', 'string', 'regex:/^[0-9a-f]{16}$/i'],
            'seq' => ['required', 'integer', 'min:1'],
            'sentAt' => ['required', 'date', 'regex:/(?:Z|\+00:00)$/i'],
            'match' => ['nullable', 'array'],
            'match.sportEventId' => ['required_with:match', 'string', 'max:255'],
            'stage' => ['required_if:event,job.stage,job.done,job.failed', 'nullable', 'string'],
            'status' => ['required_if:event,job.done,job.failed', 'nullable', 'string'],
            'highlights' => ['required_if:event,highlights.provisional,highlights.final,job.done', 'array'],
            'highlights.*' => ['required', 'array'],
            'highlights.*.id' => ['required', 'string', 'max:2048'],
            'highlights.*.groupId' => ['required', 'string', 'max:255'],
            'highlights.*.variant' => ['required', 'string', Rule::in(['main', 'short', 'replay'])],
            'highlights.*.inSec' => ['required', 'numeric', 'min:0'],
            'highlights.*.outSec' => ['required', 'numeric', 'min:0'],
            'highlights.*.inUtc' => ['nullable', 'date', 'regex:/(?:Z|\+00:00)$/i'],
            'highlights.*.outUtc' => ['nullable', 'date', 'regex:/(?:Z|\+00:00)$/i'],
            'highlights.*.moments' => ['sometimes', 'array'],
            'removed' => ['required_if:event,highlights.replaced', 'array'],
            'removed.*' => ['required', 'string', 'max:2048'],
        ]);

        if ($validator->fails() || $request->header('X-Streamcut-Event') !== ($payload['event'] ?? null)) {
            return $this->respond($logId, ['message' => 'Neispravna callback poruka.', 'errors' => $validator->errors()], 422);
        }

        foreach ($payload['highlights'] ?? [] as $highlight) {
            if ((float) $highlight['outSec'] <= (float) $highlight['inSec']) {
                return $this->respond($logId, ['message' => 'Kraj klipa mora biti posle početka.'], 422);
            }
            if (array_key_exists('inUtc', $highlight) xor array_key_exists('outUtc', $highlight)) {
                return $this->respond($logId, ['message' => 'UTC početak i kraj moraju stići zajedno.'], 422);
            }
            if (! empty($highlight['inUtc']) && ! empty($highlight['outUtc'])
                && CarbonImmutable::parse($highlight['outUtc'])->lessThanOrEqualTo(CarbonImmutable::parse($highlight['inUtc']))) {
                return $this->respond($logId, ['message' => 'UTC kraj klipa mora biti posle početka.'], 422);
            }
        }

        try {
            $result = $receiver->receive($event, $payload, $delivery);
        } catch (StreamcutConflictException $exception) {
            return $this->respond($logId, ['message' => $exception->getMessage()], 409);
        } catch (Throwable $exception) {
            $this->recordResponse($logId, ['message' => 'Greška pri obradi callback-a.'], 500);

            throw $exception;
        }

        return $this->respond($logId, $result, 202);
    }

    /** @param array<string, mixed> $body */
    private function respond(int $logId, array $body, int $status): JsonResponse
    {
        $this->recordResponse($logId, $body, $status);

        return response()->json($body, $status);
    }

    /** @param array<string, mixed> $body */
    private function recordResponse(int $logId, array $body, int $status): void
    {
        DB::table('streamcut_callback_logs')->where('id', $logId)->update([
            'http_status' => $status,
            'response' => json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}

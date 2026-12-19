<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\Models\Clip;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorLiveMonitoringClipsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $eventIds = $request->user()->liveMonitoringEvents()->pluck('events.id');

        if ($eventIds->isEmpty()) {
            return response()->json(['clips' => []]);
        }

        $clips = Clip::query()
            ->whereIn('event_id', $eventIds)
            ->whereIn('status', [ClipStatus::Pending, ClipStatus::Approved])
            ->mainReplayOrManual()
            ->with(['event:id,stream_id,streamcut_stream_id,stream_url', 'streamcutHighlight:id,clip_id,payload'])
            ->orderByDesc('occurred_at')
            ->limit(200)
            ->get();

        return response()->json(['clips' => $clips->map(function (Clip $clip): array {
            /** @var Event $event */
            $event = $clip->event;
            $payload = $clip->streamcutHighlight?->payload ?? [];
            $hasMatchingSource = $clip->source_video_url && $clip->source_video_url === $event->stream_url;
            $startEpoch = filled($payload['inUtc'] ?? null)
                ? CarbonImmutable::parse($payload['inUtc'])->getTimestampMs()
                : ($hasMatchingSource && $clip->cut_end_epoch_milliseconds !== null && $clip->cut_in_milliseconds !== null && $clip->cut_out_milliseconds !== null
                    ? $clip->cut_end_epoch_milliseconds - $clip->cut_out_milliseconds + $clip->cut_in_milliseconds
                    : $clip->occurred_at?->getTimestampMs());
            $endEpoch = filled($payload['outUtc'] ?? null)
                ? CarbonImmutable::parse($payload['outUtc'])->getTimestampMs()
                : ($hasMatchingSource && $clip->cut_end_epoch_milliseconds !== null
                    ? $clip->cut_end_epoch_milliseconds : ($startEpoch + $clip->duration_seconds * 1000));

            return [
                'id' => $clip->id,
                'eventId' => $event->id,
                'approved' => $clip->status === ClipStatus::Approved,
                'startEpoch' => $startEpoch,
                'endEpoch' => $endEpoch,
                'sourceUrl' => $clip->source_video_url,
                'startSeconds' => is_numeric($payload['inSec'] ?? null) ? (float) $payload['inSec'] : ($clip->cut_in_milliseconds !== null ? $clip->cut_in_milliseconds / 1000 : $clip->cut_in_seconds),
                'endSeconds' => is_numeric($payload['outSec'] ?? null) ? (float) $payload['outSec'] : ($clip->cut_out_milliseconds !== null ? $clip->cut_out_milliseconds / 1000 : $clip->cut_out_seconds),
                'title' => $clip->typeLabel(),
            ];
        })->all()]);
    }
}

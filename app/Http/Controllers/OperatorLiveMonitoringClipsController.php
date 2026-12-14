<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\Models\Clip;
use App\Models\Event;
use App\Models\Stream;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorLiveMonitoringClipsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $streamIds = Stream::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('name')
            ->get()
            ->filter(fn (Stream $stream): bool => $stream->protocol === 'hls' || ($stream->protocol === 'srt' && $stream->srtPath() !== null))
            ->take(4)
            ->pluck('id');

        if ($streamIds->isEmpty()) {
            return response()->json(['clips' => []]);
        }

        $clips = Clip::query()
            ->visibleTo($request->user())
            ->whereIn('status', [ClipStatus::Pending, ClipStatus::Approved])
            ->mainReplayOrManual()
            ->whereHas('event', fn ($query) => $query->where(fn ($events) => $events
                ->whereIn('streamcut_stream_id', $streamIds)
                ->orWhere(fn ($hlsEvents) => $hlsEvents
                    ->whereNull('streamcut_stream_id')
                    ->whereIn('stream_id', $streamIds))))
            ->with(['event:id,stream_id,streamcut_stream_id,stream_url', 'streamcutHighlight:id,clip_id,payload'])
            ->orderByDesc('occurred_at')
            ->limit(200)
            ->get();

        return response()->json(['clips' => $clips->map(function (Clip $clip): array {
            /** @var Event $event */
            $event = $clip->event;
            $streamId = $event->streamcut_stream_id ?? $event->stream_id;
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
                'streamId' => $streamId,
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

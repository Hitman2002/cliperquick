<?php

namespace App\Http\Controllers;

use App\Http\Resources\LiveMonitoringChannelData;
use App\Models\Event;
use App\Services\MediaEngine\ChannelMonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

class LiveMonitoringCenterController extends Controller
{
    public function index(Request $request): Response
    {
        $monitoring = $this->monitoring($request);

        return response()->view('operator.live-monitoring-center', [
            'section' => 'live-monitoring-center',
            'sections' => OperatorWorkspaceController::sections(),
            'current' => ['title' => 'Live Monitoring Center', 'description' => 'Pregled Media Engine kanala.'],
            ...$monitoring,
        ], $monitoring['mode'] === 'unavailable' ? 503 : 200)->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request): JsonResponse
    {
        $monitoring = $this->monitoring($request);

        return response()->json($monitoring, $monitoring['mode'] === 'unavailable' ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array{mode: string, channels: list<array<string, mixed>>}
     */
    private function monitoring(Request $request): array
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'operator', 'stream_operator', 'live_manager'], true) && $user->canAccessNow() && ! $user->trashed(), 403);

        if (config('media_engine.driver') !== 'mock' || ! app()->environment(['local', 'testing'])) {
            return ['mode' => 'disabled', 'channels' => []];
        }

        try {
            $snapshots = app(ChannelMonitoringService::class)->visibleChannels($user);
        } catch (RuntimeException $exception) {
            report($exception);

            return ['mode' => 'unavailable', 'channels' => []];
        }

        $eventIds = array_values(array_filter(array_column($snapshots, 'event_id')));
        $events = Event::query()->whereKey($eventIds)
            ->get(['id', 'home_team', 'away_team', 'competition', 'sport'])
            ->keyBy('id');

        return [
            'mode' => 'mock',
            'channels' => array_map(
                fn (array $snapshot): array => LiveMonitoringChannelData::fromSnapshot($snapshot, $events->get($snapshot['event_id'])),
                array_slice($snapshots, 0, 10),
            ),
        ];
    }
}

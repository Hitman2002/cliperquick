<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\MediaEngine\ChannelMonitoringService;
use App\Services\MediaEngine\MediaChannelAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminMediaChannelController extends Controller
{
    public function __construct(
        private readonly MediaChannelAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        return $this->render($request);
    }

    public function show(Request $request, string $channelId): Response
    {
        $this->authorizeAdmin($request);

        return $this->render($request, $channelId);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user() && $this->access->canManage($request->user()), 403);
    }

    private function render(Request $request, ?string $channelId = null): Response
    {
        $sections = OperatorWorkspaceController::sections();
        $driver = config('media_engine.driver');
        $channels = [];
        $state = match (true) {
            $driver === 'disabled' => 'disabled',
            $driver !== 'mock' => 'unsupported',
            ! in_array(app()->environment(), ['local', 'testing'], true) => 'mock-unavailable',
            default => 'available',
        };

        if ($state === 'available') {
            try {
                $channels = app(ChannelMonitoringService::class)->visibleChannels($request->user());
            } catch (\RuntimeException $exception) {
                report($exception);
                $state = 'unavailable';
            }
        }

        $selected = null;
        if ($channelId !== null && $state === 'available') {
            $selected = collect($channels)->firstWhere('id', $channelId);
            abort_unless($selected !== null, 404);
        }

        $events = Event::query()
            ->whereKey(array_filter(array_column($channels, 'event_id')))
            ->get(['id', 'sport', 'competition', 'home_team', 'away_team'])
            ->keyBy('id');

        return response()->view('admin-media-channels', [
            'section' => 'admin-media-channels',
            'sections' => $sections,
            'current' => ['title' => 'Media kanali', 'description' => 'Administratorski pregled Media Engine kanala.'],
            'channels' => $channels,
            'selected' => $selected,
            'events' => $events,
            'state' => $state,
        ], in_array($state, ['unavailable', 'unsupported', 'mock-unavailable'], true) ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}

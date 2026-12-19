<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\ClipType;
use App\EventStatus;
use App\Models\Clip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Models\Stream;
use App\Services\MimirTestMode;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperatorWorkspaceController extends Controller
{
    public function __invoke(Request $request, ?string $section = 'events'): View|string
    {
        $sections = static::sections();

        abort_unless(isset($sections[$section]), 404);

        $data = [
            'section' => $section,
            'sections' => $sections,
            'current' => $sections[$section],
        ];

        if ($section === 'live-monitoring') {
            $data['monitorSlots'] = $request->user()->liveMonitoringEvents()
                ->with('stream')
                ->get()
                ->mapWithKeys(function (Event $event): array {
                    $stream = $event->stream;
                    $url = $event->stream_url ?: ($stream?->protocol === 'srt'
                        ? ($stream->srtPath() ? $stream->localHlsPreviewUrl($stream->srtPath()) : null)
                        : ($stream?->protocol === 'hls' ? $stream->url : null));

                    return [(int) $event->pivot->slot => ['event' => $event, 'url' => $url]];
                });
        }

        if ($section === 'events') {
            $data += $this->eventsData($request);
        }

        if ($section === 'clipers-combo') {
            $data += $this->clipsData($request);
        }

        if ($section === 'storage-box') {
            $data += $this->storageData($request);
        }

        if ($section === 'streams') {
            $data['streams'] = Stream::query()
                ->where('user_id', $request->user()->id)
                ->latest()
                ->paginate(12);
        }

        if ($section === 'settings') {
            $data['mimirTestEnabled'] = app(MimirTestMode::class)->enabled();
            $data['mimirTestRecordings'] = MimirStream::query()->whereNotNull('test_status')->latest('id')->limit(10)->get();
        }

        $view = view('operator.workspace', $data);

        if ($section === 'events' && $request->header('X-Events-Refresh') === 'true') {
            return $view->fragment('events-list');
        }

        if ($section === 'clipers-combo' && $request->header('X-Clips-Refresh') === 'true') {
            return $view->fragment('clips-list');
        }

        if ($section === 'storage-box' && $request->header('X-Storage-Refresh') === 'true') {
            return $view->fragment('storage-list');
        }

        return $view;
    }

    /**
     * @return array<string, array{title: string, description: string, route?: string}>
     */
    public static function sections(): array
    {
        if (auth()->user()?->role === 'live_manager') {
            return [
                'live-monitoring' => ['title' => 'Live Monitoring', 'description' => 'Pregled dodeljenih prenosa uživo.'],
                'live-monitoring-center' => ['title' => 'Live Monitoring Center', 'description' => 'Pregled dodeljenih kanala.', 'route' => 'operator.live-monitoring-center'],
                'profile' => ['title' => 'Profile', 'description' => 'Podaci o vašem nalogu.'],
            ];
        }

        $sections = [
            'live-monitoring-center' => ['title' => 'Live Monitoring Center', 'description' => 'Pregled dostupnih kanala.', 'route' => 'operator.live-monitoring-center'],
            'events' => ['title' => 'Events', 'description' => 'Pregled i organizacija događaja.'],
            'clipers-combo' => ['title' => 'ClipersCombo', 'description' => 'Highlight klipovi spremni za obradu.'],
            'storage-box' => ['title' => 'Storage Box', 'description' => 'Odobreni klipovi po događajima.'],
            'streams' => ['title' => 'Streams', 'description' => 'Pregled vaših streamova.'],
            'profile' => ['title' => 'Profile', 'description' => 'Podaci o vašem nalogu.'],
            'settings' => ['title' => 'Settings', 'description' => 'Podešavanja vašeg radnog prostora.'],
        ];

        if (auth()->user()?->role === 'admin') {
            $sections = ['live-monitoring' => ['title' => 'LiveMonitroing', 'description' => 'Pregled prenosa uživo.']] + $sections;
        }

        if (auth()->user()?->role === 'admin') {
            $sections['administration'] = ['title' => 'Administration', 'description' => 'Pregled naloga i njihovog statusa.', 'route' => 'admin.administration.index'];
            $sections['admin-event-create'] = ['title' => 'Kreiraj event', 'description' => 'Kreiranje novog događaja.', 'route' => 'admin.events.create'];
            $sections['admin-live-monitoring'] = ['title' => 'Dodela streamova', 'description' => 'Dodela četiri eventa Live Manager nalogu.', 'route' => 'admin.live-monitoring.index'];
        }

        if (auth()->user()?->hasEventRestriction()) {
            unset($sections['settings']);
        }

        return $sections;
    }

    /**
     * @return array<string, mixed>
     */
    private function eventsData(Request $request): array
    {
        $shownEvents = max(12, $request->integer('shown', 12));
        $filters = [
            'from' => $request->date('from')?->toDateString(),
            'to' => $request->date('to')?->toDateString(),
            'team' => $request->string('team')->trim()->value() ?: null,
            'sort' => $request->string('sort')->trim()->value() ?: 'newest',
        ];

        $events = Event::query()
            ->visibleTo($request->user())
            ->with('stream')
            ->when($request->user()->role === 'admin', fn ($query) => $query->withCount([
                'streamcutHighlights as streamcut_ready_count' => fn ($countQuery) => $countQuery->where('state', 'final'),
                'streamcutHighlights as streamcut_missing_count' => fn ($countQuery) => $countQuery->where('state', 'needs_media'),
            ]))
            ->forTeam($filters['team'])
            ->kickingOffBetween($filters['from'], $filters['to'])
            ->when($filters['sort'] === 'oldest', fn ($query) => $query->orderBy('kickoff_at'))
            ->when($filters['sort'] === 'competition', fn ($query) => $query->orderBy('competition')->orderByDesc('kickoff_at'))
            ->when($filters['sort'] === 'newest', fn ($query) => $query->orderByDesc('kickoff_at'))
            ->paginate($shownEvents)
            ->withQueryString();

        $teams = Event::query()
            ->visibleTo($request->user())
            ->select('home_team as team')
            ->distinct()
            ->union(Event::query()->visibleTo($request->user())->select('away_team as team')->distinct())
            ->orderBy('team')
            ->pluck('team');

        return [
            'events' => $events,
            'eventsVersion' => hash('sha256', $events->getCollection()
                ->map(fn (Event $event): array => [$event->getAttributes(), $event->stream?->getAttributes()])
                ->toJson().':'.$events->total()),
            'teams' => $teams,
            'filters' => $filters,
            'eventStreams' => Stream::query()
                ->when($request->user()->role !== 'admin', fn ($query) => $query->where('user_id', $request->user()->id))
                ->orderBy('name')
                ->get(['id', 'name', 'protocol', 'url']),
            'receivedMp4s' => ! $request->user()->hasEventRestriction()
                ? MimirStream::query()->whereNotNull('url')->where('url', 'like', '%.mp4%')->latest('id')->limit(30)->get(['mimir_id', 'url']) : collect(),
            'receivedHls' => ! $request->user()->hasEventRestriction()
                ? MimirStream::query()->whereNotNull('playlist_url')->latest('id')->limit(30)->get(['mimir_id', 'playlist_url']) : collect(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function clipsData(Request $request): array
    {
        $shownClips = max(12, $request->integer('shown', 12));
        $requestedClipId = $request->query('clip') ?? old('clip_modal_id') ?? session('open_clip_modal');
        $requestedClip = filled($requestedClipId)
            ? Clip::query()->visibleTo($request->user())->with('event')->mainReplayOrManual()->where('status', ClipStatus::Pending)->find((int) $requestedClipId)
            : null;
        $group = $request->query('group') === 'finished'
            || (! $request->has('group') && $requestedClip?->event?->status === EventStatus::Finished)
                ? 'finished' : 'active';
        $filters = [
            'search' => $request->string('search')->trim()->value() ?: null,
            'type' => $request->string('type')->trim()->value() ?: null,
            'team' => $request->string('team')->trim()->value() ?: null,
            'rating' => $request->integer('rating') ?: null,
        ];

        $clips = Clip::query()
            ->visibleTo($request->user())
            ->with(['event', 'streamcutHighlight'])
            ->mainReplayOrManual()
            ->where('status', ClipStatus::Pending)
            ->whereHas('event', fn ($query) => $query->where('status', $group === 'finished' ? '=' : '!=', EventStatus::Finished))
            ->search($filters['search'])
            ->ofType($filters['type'])
            ->forTeam($filters['team'])
            ->minRating($filters['rating'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('minute')
            ->paginate($shownClips)
            ->withQueryString();

        $teams = Clip::query()
            ->visibleTo($request->user())
            ->mainReplayOrManual()
            ->where('status', ClipStatus::Pending)
            ->whereHas('event', fn ($query) => $query->where('status', $group === 'finished' ? '=' : '!=', EventStatus::Finished))
            ->whereNotNull('team_name')
            ->distinct()
            ->orderBy('team_name')
            ->pluck('team_name');

        $finishedClipsCount = Clip::query()
            ->visibleTo($request->user())
            ->mainReplayOrManual()
            ->where('status', ClipStatus::Pending)
            ->whereHas('event', fn ($query) => $query->where('status', EventStatus::Finished))
            ->count();

        return [
            'clips' => $clips,
            'clipsVersion' => hash('sha256', $clips->getCollection()
                ->map(fn (Clip $clip): array => [$clip->id, $clip->updated_at?->format('U.u')])
                ->toJson().':'.$clips->total().':'.$finishedClipsCount),
            'requestedClip' => $requestedClip,
            'teams' => $teams,
            'types' => ClipType::cases(),
            'filters' => $filters,
            'group' => $group,
            'finishedClipsCount' => $finishedClipsCount,
        ];
    }

    /** @return array<string, mixed> */
    private function storageData(Request $request): array
    {
        $shownEvents = max(12, $request->integer('shown', 12));
        $filters = [
            'from' => $request->date('from')?->toDateString(),
            'to' => $request->date('to')?->toDateString(),
            'team' => $request->string('team')->trim()->value() ?: null,
            'sort' => $request->string('sort')->trim()->value() ?: 'newest',
        ];

        $approved = fn ($query) => $query->where('status', ClipStatus::Approved)->mainReplayOrManual();
        $events = Event::query()
            ->visibleTo($request->user())
            ->whereHas('clips', $approved)
            ->withCount(['clips as approved_clips_count' => $approved])
            ->forTeam($filters['team'])
            ->kickingOffBetween($filters['from'], $filters['to'])
            ->when($filters['sort'] === 'oldest', fn ($query) => $query->orderBy('kickoff_at'))
            ->when($filters['sort'] === 'competition', fn ($query) => $query->orderBy('competition')->orderByDesc('kickoff_at'))
            ->when(! in_array($filters['sort'], ['oldest', 'competition'], true), fn ($query) => $query->orderByDesc('kickoff_at'))
            ->paginate($shownEvents)
            ->withQueryString();

        $teams = Event::query()->visibleTo($request->user())->whereHas('clips', $approved)->select('home_team as team')
            ->union(Event::query()->visibleTo($request->user())->whereHas('clips', $approved)->select('away_team as team'))
            ->orderBy('team')->pluck('team');

        $storageVersion = hash('sha256', $events->getCollection()
            ->map(fn (Event $event): array => [$event->getAttributes(), $event->approved_clips_count])
            ->toJson().':'.$events->total());

        return compact('events', 'teams', 'filters', 'storageVersion');
    }
}

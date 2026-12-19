<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\ClipType;
use App\EventStatus;
use App\Exceptions\ClipArchiveException;
use App\Jobs\ArchiveManualClip;
use App\Models\Clip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Models\Stream;
use App\Services\ClipArchiveService;
use App\Services\EventLiveScore;
use App\Services\FinalHighlightStorage;
use App\Services\FinishClipReplacement;
use App\Services\MimirApprovalLogger;
use App\Services\SportsDataClient;
use App\Sport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OperatorEventController extends Controller
{
    public function store(Request $request, SportsDataClient $sportsData): RedirectResponse
    {
        $isAdmin = $request->user()->role === 'admin';
        $isBasketball = $request->input('sport', Sport::Football->value) === Sport::Basketball->value;
        $rules = [
            'sport' => ['sometimes', Rule::enum(Sport::class)],
            'competition_name' => ['required_if:sport,basketball', 'nullable', 'string', 'max:255'],
            'home_team_name' => ['required_if:sport,basketball', 'nullable', 'string', 'max:255'],
            'away_team_name' => ['required_if:sport,basketball', 'nullable', 'string', 'max:255'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'competition_api_id' => [Rule::excludeIf($isBasketball), 'required', 'integer', 'min:1'],
            'home_club_api_id' => [Rule::excludeIf($isBasketball), 'required', 'integer', 'min:1', 'different:away_club_api_id'],
            'away_club_api_id' => [Rule::excludeIf($isBasketball), 'required', 'integer', 'min:1'],
            'stream_id' => ['required_without_all:streamcut_stream_id,first_half_mp4_url,second_half_mp4_url,mimir_id'.($isAdmin ? ',stream_url' : ''), 'nullable', 'integer', $this->streamExistsRule($request, 'hls')],
            'mimir_id' => ['nullable', 'string', Rule::exists('mimir_streams', 'mimir_id')->whereNotNull('playlist_url')],
            'streamcut_stream_id' => ['nullable', 'integer', $this->streamExistsRule($request, 'srt')],
            'streamcut_source_path' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/'],
            'streamcut_sport_event_id' => ['nullable', 'string', 'regex:/^sr:sport_event:[0-9]+$/', Rule::unique('events', 'streamcut_sport_event_id')],
            'first_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
            'second_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
        ];
        if ($isAdmin) {
            $rules['stream_url'] = ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\//i'];
            $rules['fine_cut_before_seconds'] = ['nullable', 'integer', 'between:0,120'];
            $rules['fine_cut_after_seconds'] = ['nullable', 'integer', 'between:0,120'];
        }
        $data = $request->validate($rules);

        if (filled($data['stream_url'] ?? null) && (filled($data['stream_id'] ?? null) || filled($data['mimir_id'] ?? null))) {
            throw ValidationException::withMessages(['stream_url' => 'Izaberite HLS izvor ili unesite direktan URL.']);
        }

        if ($isBasketball) {
            $competition = trim($data['competition_name']);
            $homeTeam = trim($data['home_team_name']);
            $awayTeam = trim($data['away_team_name']);
            if (strcasecmp($homeTeam, $awayTeam) === 0) {
                throw ValidationException::withMessages(['away_team_name' => 'Domaćin i gost moraju biti različiti timovi.']);
            }
            $competitionData = null;
            $homeClub = $sportsData->clubForSportByName(Sport::Basketball, $homeTeam);
            $awayClub = $sportsData->clubForSportByName(Sport::Basketball, $awayTeam);
        } else {
            $competitionData = $sportsData->competition($data['competition_api_id']);
            $homeClub = $sportsData->club($data['home_club_api_id']);
            $awayClub = $sportsData->club($data['away_club_api_id']);
            $competition = $this->sportsName($competitionData);
            $homeTeam = $this->sportsName($homeClub, true);
            $awayTeam = $this->sportsName($awayClub, true);

            $errors = array_filter([
                'competition_api_id' => $competition ? null : 'Izabrana liga trenutno nije dostupna preko API-ja.',
                'home_club_api_id' => $homeTeam ? null : 'Izabrani domaći tim trenutno nije dostupan preko API-ja.',
                'away_club_api_id' => $awayTeam ? null : 'Izabrani gostujući tim trenutno nije dostupan preko API-ja.',
            ]);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $usingMimir = filled($data['mimir_id'] ?? null);
        $stream = ! $usingMimir && filled($data['stream_id'] ?? null)
            ? $this->availableStream($request, (int) $data['stream_id'], 'hls')
            : null;
        $srtStream = ! $usingMimir && filled($data['streamcut_stream_id'] ?? null)
            ? $this->availableStream($request, (int) $data['streamcut_stream_id'], 'srt')
            : null;
        $sourcePath = $usingMimir ? null : ($srtStream?->srtPath() ?? ($data['streamcut_source_path'] ?? null));
        if ($srtStream && blank($sourcePath)) {
            throw ValidationException::withMessages(['streamcut_source_path' => 'Unesite SRT putanju ovog streama.']);
        }
        $kickoff = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['event_date'].' '.$data['event_time'], 'UTC');

        $event = Event::query()->create([
            'sport' => $data['sport'] ?? Sport::Football,
            'competition' => $competition,
            'competition_api_id' => $data['competition_api_id'] ?? null,
            'competition_logo_url' => Event::logoUrlFromSportsData($competitionData),
            'home_team' => $homeTeam,
            'home_club_api_id' => $data['home_club_api_id'] ?? null,
            'home_club_logo_url' => Event::logoUrlFromSportsData($homeClub),
            'home_club_abbreviation' => $this->clubAbbreviation($homeClub),
            'away_team' => $awayTeam,
            'away_club_api_id' => $data['away_club_api_id'] ?? null,
            'away_club_logo_url' => Event::logoUrlFromSportsData($awayClub),
            'away_club_abbreviation' => $this->clubAbbreviation($awayClub),
            'kickoff_at' => $kickoff,
            'status' => $kickoff->isPast() ? EventStatus::Live : EventStatus::Scheduled,
            'stream_id' => $stream?->id,
            'stream_url' => filled($data['mimir_id'] ?? null)
                ? MimirStream::query()->where('mimir_id', $data['mimir_id'])->value('playlist_url')
                : ($data['stream_url'] ?? $stream?->url ?? ($srtStream && $sourcePath ? $srtStream->localHlsPreviewUrl($sourcePath) : null)),
            'first_half_mp4_url' => $data['first_half_mp4_url'] ?? null,
            'second_half_mp4_url' => $data['second_half_mp4_url'] ?? null,
            'streamcut_stream_id' => $srtStream?->id,
            'streamcut_source_path' => $sourcePath,
            'streamcut_sport_event_id' => $data['streamcut_sport_event_id'] ?? null,
            'fine_cut_before_seconds' => $data['fine_cut_before_seconds'] ?? null,
            'fine_cut_after_seconds' => $data['fine_cut_after_seconds'] ?? null,
        ]);

        return redirect()->route('operator.events.show', $event)
            ->with('status', 'Event je kreiran.');
    }

    public function update(Request $request, Event $event, SportsDataClient $sportsData): RedirectResponse
    {
        $isAdmin = $request->user()->role === 'admin';
        $isBasketball = $event->sport === Sport::Basketball;
        $rules = [
            'sport' => ['sometimes', Rule::enum(Sport::class), Rule::in([$event->sport->value])],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'competition_name' => ['required', 'string', 'max:255'],
            'home_team_name' => ['required', 'string', 'max:255'],
            'away_team_name' => ['required', 'string', 'max:255'],
            'competition_api_id' => [Rule::excludeIf($isBasketball), 'nullable', 'integer', 'min:1'],
            'home_club_api_id' => [Rule::excludeIf($isBasketball), 'nullable', 'integer', 'min:1'],
            'away_club_api_id' => [Rule::excludeIf($isBasketball), 'nullable', 'integer', 'min:1'],
            'stream_id' => ['nullable', 'integer', $this->streamExistsRule($request, 'hls')],
            'mimir_id' => ['nullable', 'string', Rule::exists('mimir_streams', 'mimir_id')->whereNotNull('playlist_url')],
            'streamcut_stream_id' => ['nullable', 'integer', $this->streamExistsRule($request, 'srt')],
            'streamcut_source_path' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/'],
            'streamcut_sport_event_id' => ['nullable', 'string', 'max:255', Rule::unique('events', 'streamcut_sport_event_id')->ignore($event->id)],
            'first_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
            'second_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
        ];
        if ($isAdmin) {
            $rules['stream_url'] = ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\//i'];
            $rules['fine_cut_before_seconds'] = ['nullable', 'integer', 'between:0,120'];
            $rules['fine_cut_after_seconds'] = ['nullable', 'integer', 'between:0,120'];
        }
        $data = $request->validate($rules);

        $directUrlChanged = $isAdmin && array_key_exists('stream_url', $data) && $data['stream_url'] !== $event->stream_url;
        if ($directUrlChanged && filled($data['stream_url']) && (filled($data['stream_id'] ?? null) || filled($data['mimir_id'] ?? null))) {
            throw ValidationException::withMessages(['stream_url' => 'Izaberite HLS izvor ili unesite direktan URL.']);
        }

        $fields = [
            'competition' => ['name' => 'competition_name', 'id' => 'competition_api_id', 'logo' => 'competition_logo_url', 'lookup' => 'competition', 'error' => 'Izabrana liga trenutno nije dostupna preko API-ja.'],
            'home_team' => ['name' => 'home_team_name', 'id' => 'home_club_api_id', 'logo' => 'home_club_logo_url', 'lookup' => 'club', 'error' => 'Izabrani domaći tim trenutno nije dostupan preko API-ja.'],
            'away_team' => ['name' => 'away_team_name', 'id' => 'away_club_api_id', 'logo' => 'away_club_logo_url', 'lookup' => 'club', 'error' => 'Izabrani gostujući tim trenutno nije dostupan preko API-ja.'],
        ];
        $updates = [];
        $errors = [];

        foreach ($fields as $attribute => $field) {
            if ($isBasketball) {
                $updates[$attribute] = trim($data[$field['name']]);
                $updates[$field['id']] = null;
                $updates[$field['logo']] = null;
                if ($attribute !== 'competition') {
                    $abbreviationField = str_replace('_team', '_club_abbreviation', $attribute);
                    if ($updates[$attribute] !== $event->{$attribute} || blank($event->{$abbreviationField})) {
                        $club = $sportsData->clubForSportByName(Sport::Basketball, $updates[$attribute]);
                        $updates[$abbreviationField] = $this->clubAbbreviation($club);
                    }
                }

                continue;
            }

            $newId = $data[$field['id']] ?? null;
            $currentId = $event->{$field['id']};
            if ($newId && (int) $newId !== (int) $currentId) {
                $sportsDataRecord = $sportsData->{$field['lookup']}((int) $newId);
                $name = $this->sportsName($sportsDataRecord, $field['lookup'] === 'club');
                if (! $name) {
                    $errors[$field['id']] = $field['error'];

                    continue;
                }
                $updates[$attribute] = $name;
                $updates[$field['id']] = (int) $newId;
                $updates[$field['logo']] = Event::logoUrlFromSportsData($sportsDataRecord);
                if ($field['lookup'] === 'club') {
                    $updates[str_replace('_team', '_club_abbreviation', $attribute)] = $this->clubAbbreviation($sportsDataRecord);
                }
            } elseif (trim($data[$field['name']]) !== $event->{$attribute}) {
                $errors[$field['id']] = 'Izaberite jedan od ponuđenih rezultata.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $homeId = $updates['home_club_api_id'] ?? $event->home_club_api_id;
        $awayId = $updates['away_club_api_id'] ?? $event->away_club_api_id;
        $homeName = $updates['home_team'] ?? $event->home_team;
        $awayName = $updates['away_team'] ?? $event->away_team;
        if (($homeId && $awayId && (int) $homeId === (int) $awayId) || strcasecmp($homeName, $awayName) === 0) {
            throw ValidationException::withMessages([($isBasketball ? 'away_team_name' : 'away_club_api_id') => 'Domaćin i gost moraju biti različiti timovi.']);
        }

        $kickoff = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['event_date'].' '.$data['event_time'], 'UTC');
        $updates['kickoff_at'] = $kickoff;
        foreach (['first_half_mp4_url', 'second_half_mp4_url'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }
        if (array_key_exists('streamcut_source_path', $data)) {
            $updates['streamcut_source_path'] = $data['streamcut_source_path'];
        }
        if (array_key_exists('streamcut_stream_id', $data)) {
            $srtStream = filled($data['streamcut_stream_id'])
                ? $this->availableStream($request, (int) $data['streamcut_stream_id'], 'srt')
                : null;
            $updates['streamcut_stream_id'] = $srtStream?->id;
            $updates['streamcut_source_path'] = $srtStream?->srtPath() ?? ($data['streamcut_source_path'] ?? null);
            if ($srtStream && blank($updates['streamcut_source_path'])) {
                throw ValidationException::withMessages(['streamcut_source_path' => 'Unesite SRT putanju ovog streama.']);
            }
        }
        if (array_key_exists('streamcut_sport_event_id', $data)) {
            $updates['streamcut_sport_event_id'] = $data['streamcut_sport_event_id'];
        }

        if (filled($data['stream_id'] ?? null)) {
            $stream = $this->availableStream($request, (int) $data['stream_id'], 'hls');
            $updates['stream_id'] = $stream->id;
            $updates['stream_url'] = $stream->url;
        } elseif (isset($srtStream) && $srtStream && filled($updates['streamcut_source_path'] ?? null)
            && (blank($event->stream_url)
                || ($event->streamcut_stream_id !== null && str_starts_with($event->stream_url, rtrim((string) config('services.streamcut.preview_base_url'), '/').'/')))) {
            $updates['stream_url'] = $srtStream->localHlsPreviewUrl($updates['streamcut_source_path']);
        }
        if (filled($data['mimir_id'] ?? null)) {
            $updates['stream_url'] = MimirStream::query()->where('mimir_id', $data['mimir_id'])->value('playlist_url');
            $updates['stream_id'] = null;
            $updates['streamcut_stream_id'] = null;
            $updates['streamcut_source_path'] = null;
        }
        if ($directUrlChanged && blank($data['stream_id'] ?? null) && blank($data['mimir_id'] ?? null)) {
            $updates['stream_url'] = $data['stream_url'];
            $updates['stream_id'] = null;
        }
        foreach (['fine_cut_before_seconds', 'fine_cut_after_seconds'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        $event->update($updates);

        return redirect()->route('operator.events.show', $event)
            ->with('status', 'Event je izmenjen.');
    }

    private function streamExistsRule(Request $request, string $protocol): Exists
    {
        $rule = Rule::exists('streams', 'id')->where('protocol', $protocol);

        if ($request->user()->role !== 'admin') {
            $rule->where('user_id', $request->user()->id);
        }

        return $rule;
    }

    private function availableStream(Request $request, int $streamId, string $protocol): Stream
    {
        return Stream::query()
            ->where('protocol', $protocol)
            ->when($request->user()->role !== 'admin', fn ($query) => $query->where('user_id', $request->user()->id))
            ->findOrFail($streamId);
    }

    private function sportsName(?array $record, bool $isClub = false): ?string
    {
        $name = $isClub ? ($record['name'] ?? null) : ($record['display_name'] ?? $record['name'] ?? null);

        return is_string($name) && filled(trim($name)) ? trim($name) : null;
    }

    private function clubAbbreviation(?array $club): ?string
    {
        $abbreviation = $club['abbreviation'] ?? null;

        return is_string($abbreviation) && preg_match('/^[A-Za-z0-9]{2,10}$/', $abbreviation)
            ? strtoupper($abbreviation) : null;
    }

    public function edit(Event $event): View
    {
        return view('operator.events._create', [
            'editingEvent' => $event->load('stream')->loadCount([
                'streamcutHighlights as streamcut_ready_count' => fn ($query) => $query->where('state', 'final'),
                'streamcutHighlights as streamcut_missing_count' => fn ($query) => $query->where('state', 'needs_media'),
            ]),
            'eventStreams' => Stream::query()->when(auth()->user()->role !== 'admin', fn ($query) => $query->where('user_id', auth()->id()))->orderBy('name')->get(['id', 'name', 'protocol', 'url']),
            'receivedMp4s' => ! auth()->user()->hasEventRestriction()
                ? MimirStream::query()->whereNotNull('url')->where('url', 'like', '%.mp4%')->latest('id')->limit(30)->get(['mimir_id', 'url']) : collect(),
            'receivedHls' => ! auth()->user()->hasEventRestriction()
                ? MimirStream::query()->whereNotNull('playlist_url')->latest('id')->limit(30)->get(['mimir_id', 'playlist_url']) : collect(),
        ]);
    }

    public function show(Event $event, EventLiveScore $liveScore): View
    {
        $event->load(['stream', 'streamcutStream']);
        if (auth()->user()->role === 'admin') {
            $event->loadCount([
                'streamcutHighlights as streamcut_ready_count' => fn ($query) => $query->where('state', 'final'),
                'streamcutHighlights as streamcut_missing_count' => fn ($query) => $query->where('state', 'needs_media'),
            ]);
        }
        $sections = OperatorWorkspaceController::sections();
        $approvedClips = $event->clips()
            ->with(['event', 'streamcutHighlight'])
            ->where('status', ClipStatus::Approved)
            ->mainReplayOrManual()
            ->latest('occurred_at')
            ->get();
        $pendingCount = $event->clips()->where('status', ClipStatus::Pending)->mainReplayOrManual()->count();
        $timelineClips = $event->clips()
            ->whereIn('status', [ClipStatus::Pending, ClipStatus::Approved])
            ->mainReplayOrManual()
            ->with(['event', 'streamcutHighlight'])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        return view('operator.events.show', [
            'event' => $event,
            'approvedClips' => $approvedClips,
            'pendingCount' => $pendingCount,
            'timelineClips' => $timelineClips,
            'liveScore' => $liveScore->fromClips($event, $timelineClips),
            'clipTypes' => ClipType::operatorTypes($event->sport),
            'eventStreams' => Stream::query()->when(auth()->user()->role !== 'admin', fn ($query) => $query->where('user_id', auth()->id()))->orderBy('name')->get(['id', 'name', 'protocol', 'url']),
            'receivedMp4s' => ! auth()->user()->hasEventRestriction()
                ? MimirStream::query()->whereNotNull('url')->where('url', 'like', '%.mp4%')->latest('id')->limit(30)->get(['mimir_id', 'url']) : collect(),
            'receivedHls' => ! auth()->user()->hasEventRestriction()
                ? MimirStream::query()->whereNotNull('playlist_url')->latest('id')->limit(30)->get(['mimir_id', 'playlist_url']) : collect(),
            'section' => 'events',
            'sections' => $sections,
            'current' => $sections['events'],
        ]);
    }

    public function liveScore(Event $event, EventLiveScore $liveScore): JsonResponse
    {
        return response()->json($liveScore->forEvent($event))
            ->header('Cache-Control', 'no-store');
    }

    public function recording(Event $event): BinaryFileResponse
    {
        $path = Storage::disk('local')->path($event->recordingPath());
        abort_unless(is_file($path), 404);
        clearstatcache(true, $path);

        return response()->file($path, [
            'Content-Type' => 'video/mp4',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function players(Request $request, Event $event, SportsDataClient $sportsData): JsonResponse
    {
        $team = $request->validate([
            'team' => ['required', Rule::in([$event->home_team, $event->away_team])],
        ])['team'];

        if ($event->sport === Sport::Basketball) {
            return response()->json(['players' => []]);
        }

        $clubId = $team === $event->home_team
            ? ($event->home_club_api_id ?? $event->homeClub()['id'] ?? null)
            : ($event->away_club_api_id ?? $event->awayClub()['id'] ?? null);
        $players = $clubId ? $sportsData->clubPlayers((int) $clubId) : null;

        if ($players === null) {
            return response()->json(['message' => 'Spisak igrača trenutno nije dostupan.'], 503);
        }

        return response()->json(['players' => $players]);
    }

    public function storeClip(Request $request, Event $event, ClipArchiveService $archive, MimirApprovalLogger $mimirLogger, FinalHighlightStorage $finalHighlights, FinishClipReplacement $replacement): RedirectResponse|JsonResponse
    {
        if (blank($event->stream_url) && blank($event->first_half_mp4_url) && blank($event->second_half_mp4_url)) {
            throw ValidationException::withMessages(['stream_url' => 'Povežite video izvor pre ručnog označavanja klipa.']);
        }

        $data = $request->validate([
            'type' => ['required', Rule::enum(ClipType::class)->only(ClipType::operatorTypes($event->sport))],
            'team_name' => ['required', Rule::in([$event->home_team, $event->away_team])],
            'player_name' => ['nullable', 'string', 'max:255'],
            'rating' => ['sometimes', 'required', 'integer', 'between:1,10'],
            'minute' => ['nullable', 'integer', 'between:0,130'],
            'cut_in_seconds' => ['required', 'integer', 'min:0'],
            'cut_out_seconds' => ['required', 'integer', 'gt:cut_in_seconds'],
            'cut_in_milliseconds' => ['nullable', 'integer', 'min:0'],
            'cut_out_milliseconds' => ['nullable', 'integer', 'min:1'],
            'cut_end_epoch_milliseconds' => ['nullable', 'integer', 'min:1'],
            'pivot_milliseconds' => ['nullable', 'integer', 'min:0', 'max:65535000'],
            'occurred_at' => ['required', 'date'],
            'source_video_url' => ['nullable', 'string', Rule::in(array_filter([$event->stream_url, $event->first_half_mp4_url, $event->second_half_mp4_url]))],
            'replace_clip_id' => ['nullable', 'integer', Rule::exists('clips', 'id')->where(fn ($query) => $query
                ->where('event_id', $event->id)->where('status', ClipStatus::Approved->value))],
        ]);

        $replaceClipId = isset($data['replace_clip_id']) ? (int) $data['replace_clip_id'] : null;
        unset($data['replace_clip_id']);
        $data['source_video_url'] ??= $event->stream_url;

        $duration = $data['cut_out_seconds'] - $data['cut_in_seconds'];
        $hasPreciseCut = isset($data['cut_in_milliseconds'], $data['cut_out_milliseconds'], $data['cut_end_epoch_milliseconds']);
        $hasAnyPreciseValue = isset($data['cut_in_milliseconds']) || isset($data['cut_out_milliseconds']) || isset($data['cut_end_epoch_milliseconds']);
        if ($hasAnyPreciseValue && ! $hasPreciseCut) {
            throw ValidationException::withMessages(['cut_in_milliseconds' => 'Nedostaju precizna vremena reza.']);
        }
        if ($hasPreciseCut) {
            $durationMilliseconds = $data['cut_out_milliseconds'] - $data['cut_in_milliseconds'];
            if ($durationMilliseconds <= 0 || $durationMilliseconds > 65535000
                || (int) floor($data['cut_in_milliseconds'] / 1000) !== (int) $data['cut_in_seconds']
                || (int) ceil($data['cut_out_milliseconds'] / 1000) !== (int) $data['cut_out_seconds']
                || abs(CarbonImmutable::parse($data['occurred_at'])->getTimestampMs() - $data['cut_end_epoch_milliseconds']) > 1) {
                throw ValidationException::withMessages(['cut_out_milliseconds' => 'Precizna vremena reza nisu usklađena.']);
            }
            $duration = (int) ceil($durationMilliseconds / 1000);
        }
        if ($duration > 65535) {
            throw ValidationException::withMessages(['cut_out_seconds' => 'Izabrani klip je predugačak.']);
        }
        if (isset($data['pivot_milliseconds']) && $data['pivot_milliseconds'] > ($hasPreciseCut ? $durationMilliseconds : $duration * 1000)) {
            throw ValidationException::withMessages(['pivot_milliseconds' => 'Pivot mora biti unutar izabranog klipa.']);
        }

        $isMp4 = in_array($data['source_video_url'], array_filter([$event->first_half_mp4_url, $event->second_half_mp4_url]), true);
        if ($isMp4 && $hasPreciseCut) {
            throw ValidationException::withMessages(['cut_in_milliseconds' => 'Precizna vremena su dostupna samo za prenos uživo.']);
        }
        if (! $isMp4 && $data['source_video_url'] !== $event->stream_url) {
            throw ValidationException::withMessages(['source_video_url' => 'Izaberite video izvor ovog eventa.']);
        }
        if ($request->expectsJson()) {
            $clip = $event->clips()->create([
                ...$data,
                'status' => ClipStatus::Processing,
                'rating' => $data['rating'] ?? 1,
                'duration_seconds' => $duration,
            ]);
            try {
                ArchiveManualClip::dispatch($clip->id, $replaceClipId);
            } catch (\Throwable $exception) {
                $clip->delete();
                throw $exception;
            }

            return response()->json([
                'status' => 'processing',
                'status_url' => route('operator.events.clips.status', [$event, $clip]),
            ], 202);
        }

        $clip = $event->clips()->create([
            ...$data,
            'status' => ClipStatus::Processing,
            'rating' => $data['rating'] ?? 1,
            'duration_seconds' => $duration,
        ]);
        $localPath = null;
        $videoPath = null;
        try {
            if ($isMp4) {
                $localPath = $archive->archiveRemoteMp4($event, $data['source_video_url'], $data['cut_in_seconds'], $data['cut_out_seconds']);
            } else {
                $localPath = $archive->archive(
                    $event,
                    $hasPreciseCut
                        ? CarbonImmutable::createFromTimestamp($data['cut_end_epoch_milliseconds'] / 1000, 'UTC')
                        : CarbonImmutable::parse($data['occurred_at']),
                    $hasPreciseCut ? $durationMilliseconds / 1000 : $duration,
                );
            }
            $videoPath = $finalHighlights->publish($clip, $localPath);
            if ($replaceClipId !== null) {
                $replacement->complete($clip, $replaceClipId, $videoPath);
            } else {
                $clip->update(['status' => ClipStatus::Approved, 'video_path' => $videoPath]);
            }
        } catch (ClipArchiveException $exception) {
            $clip->delete();
            if ($videoPath) {
                $archive->deleteArchivedMedia($videoPath);
            }
            if ($localPath && $localPath !== $videoPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            throw ValidationException::withMessages(['cut_in_seconds' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            $clip->delete();
            if ($videoPath) {
                $archive->deleteArchivedMedia($videoPath);
            }
            if ($localPath && $localPath !== $videoPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            throw $exception;
        }

        if ($videoPath !== $localPath) {
            try {
                $archive->deleteArchivedMedia($localPath);
            } catch (\Throwable $exception) {
                Log::warning('Privremeni medij odobrenog klipa nije obrisan.', ['clip_id' => $clip->id, 'exception' => $exception]);
            }
        }
        try {
            if ($mimirLogger->recordingIdFor($clip) !== null) {
                $mimirLogger->record($clip);
            }
        } catch (\Throwable $exception) {
            Log::warning('Odobreni klip nije poslat u Mimir.', ['clip_id' => $clip->id, 'exception' => $exception]);
        }

        return redirect()->route('operator.events.show', $event)
            ->with('status', $replaceClipId !== null ? 'Klip je dorađen i zamenjen.' : 'Klip je sačuvan i odobren.');
    }

    public function clipStatus(Event $event, Clip $clip): JsonResponse
    {
        abort_unless($clip->event_id === $event->id, 404);

        return response()->json([
            'status' => $clip->status->value,
            'error' => $clip->status === ClipStatus::Failed
                ? ($clip->processing_error ?: 'Obrada klipa nije uspela. Proverite video izvor.') : null,
            'title' => $clip->status === ClipStatus::Approved ? $clip->title() : null,
            'video_url' => $clip->status === ClipStatus::Approved && $clip->video_path
                ? route('operator.clips.video', $clip) : null,
            'poster_url' => $clip->status === ClipStatus::Approved && $clip->posterPath()
                ? route('operator.clips.poster', $clip) : null,
        ]);
    }
}

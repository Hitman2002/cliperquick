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
use App\Services\MimirApprovalLogger;
use App\Services\SportsDataClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OperatorEventController extends Controller
{
    public function store(Request $request, SportsDataClient $sportsData): RedirectResponse
    {
        $data = $request->validate([
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'competition_api_id' => ['required', 'integer', 'min:1'],
            'home_club_api_id' => ['required', 'integer', 'min:1', 'different:away_club_api_id'],
            'away_club_api_id' => ['required', 'integer', 'min:1'],
            'stream_id' => ['required_without_all:streamcut_stream_id,first_half_mp4_url,second_half_mp4_url,mimir_id', 'nullable', 'integer', Rule::exists('streams', 'id')
                ->where('user_id', $request->user()->id)
                ->where('protocol', 'hls')],
            'mimir_id' => ['nullable', 'string', Rule::exists('mimir_streams', 'mimir_id')->whereNotNull('playlist_url')],
            'streamcut_stream_id' => ['nullable', 'integer', Rule::exists('streams', 'id')
                ->where('user_id', $request->user()->id)
                ->where('protocol', 'srt')],
            'streamcut_source_path' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/'],
            'streamcut_sport_event_id' => ['nullable', 'string', 'regex:/^sr:sport_event:[0-9]+$/', Rule::unique('events', 'streamcut_sport_event_id')],
            'first_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
            'second_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
        ]);

        $competition = $this->sportsName($sportsData->competition($data['competition_api_id']));
        $homeTeam = $this->sportsName($sportsData->club($data['home_club_api_id']));
        $awayTeam = $this->sportsName($sportsData->club($data['away_club_api_id']));

        $errors = array_filter([
            'competition_api_id' => $competition ? null : 'Izabrana liga trenutno nije dostupna preko API-ja.',
            'home_club_api_id' => $homeTeam ? null : 'Izabrani domaći tim trenutno nije dostupan preko API-ja.',
            'away_club_api_id' => $awayTeam ? null : 'Izabrani gostujući tim trenutno nije dostupan preko API-ja.',
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $usingMimir = filled($data['mimir_id'] ?? null);
        $stream = ! $usingMimir && filled($data['stream_id'] ?? null)
            ? Stream::query()->where('user_id', $request->user()->id)->where('protocol', 'hls')->findOrFail($data['stream_id'])
            : null;
        $srtStream = ! $usingMimir && filled($data['streamcut_stream_id'] ?? null)
            ? Stream::query()->where('user_id', $request->user()->id)->where('protocol', 'srt')->findOrFail($data['streamcut_stream_id'])
            : null;
        $sourcePath = $usingMimir ? null : ($srtStream?->srtPath() ?? ($data['streamcut_source_path'] ?? null));
        if ($srtStream && blank($sourcePath)) {
            throw ValidationException::withMessages(['streamcut_source_path' => 'Unesite SRT putanju ovog streama.']);
        }
        $kickoff = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['event_date'].' '.$data['event_time'], 'UTC');

        $event = Event::query()->create([
            'competition' => $competition,
            'competition_api_id' => $data['competition_api_id'],
            'home_team' => $homeTeam,
            'home_club_api_id' => $data['home_club_api_id'],
            'away_team' => $awayTeam,
            'away_club_api_id' => $data['away_club_api_id'],
            'kickoff_at' => $kickoff,
            'status' => $kickoff->isPast() ? EventStatus::Live : EventStatus::Scheduled,
            'stream_id' => $stream?->id,
            'stream_url' => filled($data['mimir_id'] ?? null)
                ? MimirStream::query()->where('mimir_id', $data['mimir_id'])->value('playlist_url')
                : ($stream?->url ?? ($srtStream && $sourcePath ? $srtStream->localHlsPreviewUrl($sourcePath) : null)),
            'first_half_mp4_url' => $data['first_half_mp4_url'] ?? null,
            'second_half_mp4_url' => $data['second_half_mp4_url'] ?? null,
            'streamcut_stream_id' => $srtStream?->id,
            'streamcut_source_path' => $sourcePath,
            'streamcut_sport_event_id' => $data['streamcut_sport_event_id'] ?? null,
        ]);

        return redirect()->route('operator.events.show', $event)
            ->with('status', 'Event je kreiran.');
    }

    public function update(Request $request, Event $event, SportsDataClient $sportsData): RedirectResponse
    {
        $data = $request->validate([
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'competition_name' => ['required', 'string', 'max:255'],
            'home_team_name' => ['required', 'string', 'max:255'],
            'away_team_name' => ['required', 'string', 'max:255'],
            'competition_api_id' => ['nullable', 'integer', 'min:1'],
            'home_club_api_id' => ['nullable', 'integer', 'min:1'],
            'away_club_api_id' => ['nullable', 'integer', 'min:1'],
            'stream_id' => ['nullable', 'integer', Rule::exists('streams', 'id')
                ->where('user_id', $request->user()->id)
                ->where('protocol', 'hls')],
            'mimir_id' => ['nullable', 'string', Rule::exists('mimir_streams', 'mimir_id')->whereNotNull('playlist_url')],
            'streamcut_stream_id' => ['nullable', 'integer', Rule::exists('streams', 'id')
                ->where('user_id', $request->user()->id)
                ->where('protocol', 'srt')],
            'streamcut_source_path' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/'],
            'streamcut_sport_event_id' => ['nullable', 'string', 'max:255', Rule::unique('events', 'streamcut_sport_event_id')->ignore($event->id)],
            'first_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
            'second_half_mp4_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\/[^?#]+\.mp4(?:[?#].*)?$/i'],
        ]);

        $fields = [
            'competition' => ['name' => 'competition_name', 'id' => 'competition_api_id', 'lookup' => 'competition', 'error' => 'Izabrana liga trenutno nije dostupna preko API-ja.'],
            'home_team' => ['name' => 'home_team_name', 'id' => 'home_club_api_id', 'lookup' => 'club', 'error' => 'Izabrani domaći tim trenutno nije dostupan preko API-ja.'],
            'away_team' => ['name' => 'away_team_name', 'id' => 'away_club_api_id', 'lookup' => 'club', 'error' => 'Izabrani gostujući tim trenutno nije dostupan preko API-ja.'],
        ];
        $updates = [];
        $errors = [];

        foreach ($fields as $attribute => $field) {
            $newId = $data[$field['id']] ?? null;
            $currentId = $event->{$field['id']};
            if ($newId && (int) $newId !== (int) $currentId) {
                $name = $this->sportsName($sportsData->{$field['lookup']}((int) $newId));
                if (! $name) {
                    $errors[$field['id']] = $field['error'];

                    continue;
                }
                $updates[$attribute] = $name;
                $updates[$field['id']] = (int) $newId;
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
            throw ValidationException::withMessages(['away_club_api_id' => 'Domaćin i gost moraju biti različiti timovi.']);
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
                ? Stream::query()->where('user_id', $request->user()->id)->where('protocol', 'srt')->findOrFail($data['streamcut_stream_id'])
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
            $stream = Stream::query()->where('user_id', $request->user()->id)->where('protocol', 'hls')->findOrFail($data['stream_id']);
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

        $event->update($updates);

        return redirect()->route('operator.events.show', $event)
            ->with('status', 'Event je izmenjen.');
    }

    private function sportsName(?array $record): ?string
    {
        $name = $record['display_name'] ?? $record['name'] ?? null;

        return is_string($name) && filled(trim($name)) ? trim($name) : null;
    }

    public function show(Event $event): View
    {
        $event->load(['stream', 'streamcutStream']);
        $sections = OperatorWorkspaceController::sections();
        $approvedClips = $event->clips()
            ->where('status', ClipStatus::Approved)
            ->mainReplayOrManual()
            ->latest('occurred_at')
            ->get();
        $pendingCount = $event->clips()->where('status', ClipStatus::Pending)->mainReplayOrManual()->count();
        $timelineClips = $event->clips()
            ->whereIn('status', [ClipStatus::Pending, ClipStatus::Approved])
            ->mainReplayOrManual()
            ->with('streamcutHighlight')
            ->orderBy('occurred_at')
            ->get();

        return view('operator.events.show', [
            'event' => $event,
            'approvedClips' => $approvedClips,
            'pendingCount' => $pendingCount,
            'timelineClips' => $timelineClips,
            'clipTypes' => ClipType::cases(),
            'eventStreams' => Stream::query()->where('user_id', auth()->id())->orderBy('name')->get(['id', 'name', 'protocol', 'url']),
            'receivedMp4s' => MimirStream::query()->whereNotNull('url')->where('url', 'like', '%.mp4%')->latest('id')->limit(30)->get(['mimir_id', 'url']),
            'receivedHls' => MimirStream::query()->whereNotNull('playlist_url')->latest('id')->limit(30)->get(['mimir_id', 'playlist_url']),
            'section' => 'events',
            'sections' => $sections,
            'current' => $sections['events'],
        ]);
    }

    public function players(Request $request, Event $event, SportsDataClient $sportsData): JsonResponse
    {
        $team = $request->validate([
            'team' => ['required', Rule::in([$event->home_team, $event->away_team])],
        ])['team'];

        $clubId = $team === $event->home_team
            ? ($event->home_club_api_id ?? $event->homeClub()['id'] ?? null)
            : ($event->away_club_api_id ?? $event->awayClub()['id'] ?? null);
        $players = $clubId ? $sportsData->clubPlayers((int) $clubId) : null;

        if ($players === null) {
            return response()->json(['message' => 'Spisak igrača trenutno nije dostupan.'], 503);
        }

        return response()->json(['players' => $players]);
    }

    public function storeClip(Request $request, Event $event, ClipArchiveService $archive, MimirApprovalLogger $mimirLogger): RedirectResponse|JsonResponse
    {
        if (blank($event->stream_url) && blank($event->first_half_mp4_url) && blank($event->second_half_mp4_url)) {
            throw ValidationException::withMessages(['stream_url' => 'Povežite video izvor pre ručnog označavanja klipa.']);
        }

        $data = $request->validate([
            'type' => ['required', Rule::enum(ClipType::class)],
            'team_name' => ['required', Rule::in([$event->home_team, $event->away_team])],
            'player_name' => ['nullable', 'string', 'max:255'],
            'rating' => ['sometimes', 'required', 'integer', 'between:1,10'],
            'minute' => ['nullable', 'integer', 'between:0,130'],
            'cut_in_seconds' => ['required', 'integer', 'min:0'],
            'cut_out_seconds' => ['required', 'integer', 'gt:cut_in_seconds'],
            'occurred_at' => ['required', 'date'],
            'source_video_url' => ['nullable', 'string', Rule::in(array_filter([$event->stream_url, $event->first_half_mp4_url, $event->second_half_mp4_url]))],
        ]);

        $data['source_video_url'] ??= $event->stream_url;

        $duration = $data['cut_out_seconds'] - $data['cut_in_seconds'];
        if ($duration > 65535) {
            throw ValidationException::withMessages(['cut_out_seconds' => 'Izabrani klip je predugačak.']);
        }

        $isMp4 = in_array($data['source_video_url'], array_filter([$event->first_half_mp4_url, $event->second_half_mp4_url]), true);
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
                ArchiveManualClip::dispatch($clip->id);
            } catch (\Throwable $exception) {
                $clip->delete();
                throw $exception;
            }

            return response()->json([
                'status' => 'processing',
                'status_url' => route('operator.events.clips.status', [$event, $clip]),
            ], 202);
        }

        $videoPath = null;
        try {
            if ($isMp4) {
                $videoPath = $archive->archiveRemoteMp4($event, $data['source_video_url'], $data['cut_in_seconds'], $data['cut_out_seconds']);
            } else {
                $videoPath = $archive->archive($event, CarbonImmutable::parse($data['occurred_at']), $duration);
            }
        } catch (ClipArchiveException $exception) {
            throw ValidationException::withMessages(['cut_in_seconds' => $exception->getMessage()]);
        }

        $clip = null;
        try {
            $clip = $event->clips()->create([
                ...$data,
                'status' => ClipStatus::Approved,
                'rating' => $data['rating'] ?? 1,
                'duration_seconds' => $duration,
                'video_path' => $videoPath,
                'source_video_url' => $data['source_video_url'],
            ]);
            if ($isMp4) {
                $mimirLogger->record($clip);
            }
        } catch (\Throwable $exception) {
            $clip?->delete();
            if ($videoPath) {
                $archive->deleteArchivedMedia($videoPath);
            }
            throw $exception;
        }

        return redirect()->route('operator.events.show', $event)
            ->with('status', 'Klip je sačuvan i odobren.');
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

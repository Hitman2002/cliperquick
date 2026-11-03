<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Services\ClipArchiveService;
use App\Services\ClipTagBuilder;
use App\Services\MimirApprovalLogger;
use App\Services\SportsDataClient;
use App\Services\StreamcutContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperatorClipController extends Controller
{
    public function __construct(private readonly ClipTagBuilder $tagBuilder) {}

    public function show(Clip $clip): RedirectResponse
    {
        if ($clip->status === ClipStatus::Approved) {
            return redirect()->route('operator.storage.show', $clip->event);
        }

        return redirect()->route('operator.workspace', [
            'section' => 'clipers-combo',
            'clip' => $clip->id,
        ]);
    }

    public function video(Request $request, Clip $clip): StreamedResponse
    {
        return $this->streamVideo($request, $clip, $clip->video_path);
    }

    public function videoHls(Clip $clip, string $file): StreamedResponse
    {
        return $this->streamHls($clip, $clip->video_path, $file);
    }

    public function poster(Clip $clip): StreamedResponse
    {
        $path = $clip->posterPath();
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function context(Clip $clip, StreamcutContextService $context): JsonResponse
    {
        try {
            $clip = $context->ensure($clip);
        } catch (ClipArchiveException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'retryable' => str_contains($exception->getMessage(), 'još nije dostupan'),
            ], 409);
        }

        return response()->json([
            'url' => str_ends_with((string) $clip->context_video_path, '.m3u8')
                ? route('operator.clips.context.hls', [$clip, 'index.m3u8'])
                : route('operator.clips.context.video', $clip),
            'format' => str_ends_with((string) $clip->context_video_path, '.m3u8') ? 'hls' : 'mp4',
            'cutIn' => $clip->cut_in_seconds ?? $clip->context_cut_in_seconds,
            'cutOut' => $clip->cut_out_seconds ?? $clip->context_cut_out_seconds,
            'before' => $clip->event->fineCutBeforeSeconds(),
            'after' => $clip->event->fineCutAfterSeconds(),
        ]);
    }

    public function contextVideo(Request $request, Clip $clip): StreamedResponse
    {
        return $this->streamVideo($request, $clip, $clip->context_video_path);
    }

    public function contextHls(Clip $clip, string $file): StreamedResponse
    {
        return $this->streamHls($clip, $clip->context_video_path, $file);
    }

    private function streamHls(Clip $clip, ?string $path, string $file): StreamedResponse
    {
        abort_unless($path
            && preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f-]+/index\.m3u8$~i', $path)
            && preg_match('/^(?:index\.m3u8|segment-\d{5}\.ts)$/', $file), 404);
        $filePath = dirname($path).'/'.$file;
        abort_unless(Storage::disk('local')->exists($filePath), 404);

        return Storage::disk('local')->response($filePath, null, [
            'Content-Type' => $file === 'index.m3u8' ? 'application/vnd.apple.mpegurl' : 'video/mp2t',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function streamVideo(Request $request, Clip $clip, ?string $path): StreamedResponse
    {
        abort_unless($path && preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\.mp4$~i', $path)
            && Storage::disk('local')->exists($path), 404);

        $size = Storage::disk('local')->size($path);
        abort_unless($size > 0, 404);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        $range = $request->header('Range');
        if ($range !== null) {
            abort_unless(preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches) && ($matches[1] !== '' || $matches[2] !== ''), 416);
            if ($matches[1] === '') {
                $start = max(0, $size - (int) $matches[2]);
            } else {
                $start = (int) $matches[1];
                $end = $matches[2] === '' ? $end : min($end, (int) $matches[2]);
            }
            abort_unless($start <= $end && $start < $size, 416);
            $status = 206;
        }

        $headers = [
            'Content-Type' => 'video/mp4',
            'Cache-Control' => 'private, max-age=3600',
            'Accept-Ranges' => 'bytes',
            'Content-Length' => (string) ($end - $start + 1),
        ];
        if ($status === 206) {
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }

        $file = Storage::disk('local')->path($path);

        return response()->stream(static function () use ($file, $start, $end): void {
            $stream = fopen($file, 'rb');
            if ($stream === false) {
                return;
            }
            try {
                fseek($stream, $start);
                $remaining = $end - $start + 1;
                while ($remaining > 0 && ! feof($stream)) {
                    $chunk = fread($stream, min(65536, $remaining));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
            } finally {
                fclose($stream);
            }
        }, $status, $headers);
    }

    public function players(Request $request, Clip $clip): JsonResponse
    {
        $event = $clip->event;
        $team = $request->validate([
            'team' => ['required', Rule::in([$event->home_team, $event->away_team])],
        ])['team'];

        $players = $this->playersForTeam($clip, $team);

        if ($players === null) {
            return response()->json(['message' => 'Spisak igrača trenutno nije dostupan.'], 503);
        }

        return response()->json(['players' => $players]);
    }

    public function tags(Request $request, Clip $clip): JsonResponse
    {
        $event = $clip->event;
        $data = $request->validate([
            'team' => ['required', Rule::in([$event->home_team, $event->away_team])],
            'player' => ['nullable', 'string', 'max:255'],
        ]);

        if (filled($data['player'] ?? null)) {
            $players = $this->playersForTeam($clip, $data['team']);

            if ($players === null) {
                return response()->json(['message' => 'Podaci o igraču trenutno nisu dostupni.'], 503);
            }

            if (! in_array($data['player'], $players, true)) {
                throw ValidationException::withMessages(['player' => 'Izaberite igrača iz odabranog tima.']);
            }
        }

        return response()->json(['tags' => $this->tagBuilder->build($clip, $data['team'], $data['player'] ?? null)]);
    }

    public function approve(Clip $clip, ClipArchiveService $archive, StreamcutContextService $context, MimirApprovalLogger $mimirLogger): RedirectResponse
    {
        if (str_ends_with((string) $clip->video_path, '.m3u8')) {
            try {
                $clip = $context->ensure($clip);
                $path = $archive->trimStoredContext($clip, $clip->context_cut_in_seconds, $clip->context_cut_out_seconds);
            } catch (ClipArchiveException $exception) {
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
            $oldPath = $clip->video_path;
            try {
                $clip->update(['video_path' => $path, 'status' => ClipStatus::Approved]);
            } catch (\Throwable $exception) {
                $archive->deleteArchivedMedia($path);
                throw $exception;
            }
            $archive->deleteArchivedMedia($oldPath);
            $mimirLogger->record($clip);

            return $this->backToCaller()->with('status', 'Klip je odobren.')->with('open_clip_modal', $clip->id);
        }
        $path = null;
        $oldPosterPath = $clip->posterPath();
        if (! $clip->video_path && $this->hasMp4Source($clip)) {
            try {
                $start = (int) ($clip->cut_in_seconds ?? 0);
                $end = (int) ($clip->cut_out_seconds ?? ($start + $clip->duration_seconds));
                $path = $archive->archiveRemoteMp4($clip->event, $clip->source_video_url, $start, $end);
            } catch (ClipArchiveException $exception) {
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
        }
        try {
            $clip->update(['status' => ClipStatus::Approved, 'video_path' => $path ?? $clip->video_path]);
        } catch (\Throwable $exception) {
            $archive->deleteArchivedMedia($path);
            throw $exception;
        }
        if ($path && $oldPosterPath) {
            Storage::disk('local')->delete($oldPosterPath);
        }
        $mimirLogger->record($clip);

        return $this->backToCaller()->with('status', 'Klip je odobren.')->with('open_clip_modal', $clip->id);
    }

    public function update(Request $request, Clip $clip, ClipArchiveService $archive, StreamcutContextService $context, MimirApprovalLogger $mimirLogger): RedirectResponse
    {
        $event = $clip->event;
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'type' => ['required', Rule::enum(ClipType::class)],
            'team_name' => ['required', Rule::in([$event->home_team, $event->away_team])],
            'player_name' => ['nullable', 'string', 'max:255'],
            'minute' => ['nullable', 'integer', 'between:0,130'],
            'home_score_at_clip' => ['nullable', 'integer', 'between:0,99'],
            'away_score_at_clip' => ['nullable', 'integer', 'between:0,99'],
            'rating' => ['required', 'integer', 'between:1,10'],
            'cut_in_seconds' => ['nullable', 'integer', 'min:0', 'required_with:cut_out_seconds'],
            'cut_out_seconds' => ['nullable', 'integer', 'min:1', 'gt:cut_in_seconds', 'required_with:cut_in_seconds'],
        ]);

        $team = array_key_exists('team_name', $data) ? $data['team_name'] : $clip->team_name;
        $player = array_key_exists('player_name', $data)
            ? $data['player_name']
            : ($team === $clip->team_name ? $clip->player_name : null);

        if ($team !== $clip->team_name) {
            $data['player_name'] = $player;
        }

        if (filled($player)) {
            if (blank($team)) {
                throw ValidationException::withMessages(['player_name' => 'Najpre izaberite tim.']);
            }

            if ($clip->team_name !== $team || $clip->player_name !== $player) {
                $players = $this->playersForTeam($clip, $team);

                if ($players === null) {
                    throw ValidationException::withMessages(['player_name' => 'Spisak igrača trenutno nije dostupan. Pokušajte ponovo.']);
                }

                if (! in_array($player, $players, true)) {
                    throw ValidationException::withMessages(['player_name' => 'Izaberite igrača iz odabranog tima.']);
                }
            }
        }

        if ($data['decision'] === 'approve' && str_ends_with((string) $clip->video_path, '.m3u8')
            && ! ($clip->context_video_path && Storage::disk('local')->exists($clip->context_video_path))) {
            try {
                $clip = $context->ensure($clip);
            } catch (ClipArchiveException $exception) {
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
        }
        $hasContext = $clip->context_video_path && Storage::disk('local')->exists($clip->context_video_path);
        if ($hasContext) {
            $data['cut_in_seconds'] ??= $clip->cut_in_seconds ?? $clip->context_cut_in_seconds;
            $data['cut_out_seconds'] ??= $clip->cut_out_seconds ?? $clip->context_cut_out_seconds;
            $maxEnd = $clip->context_cut_out_seconds + $clip->context_after_seconds;
            if ($data['cut_in_seconds'] < 0 || $data['cut_out_seconds'] <= $data['cut_in_seconds'] || $data['cut_out_seconds'] > $maxEnd) {
                throw ValidationException::withMessages(['cut_out_seconds' => 'Izaberite rez unutar sačuvanog materijala.']);
            }
        } elseif (($clip->video_path && str_starts_with($clip->video_path, 'approved-clips/')) || $clip->isUnarchivedLiveCut()) {
            unset($data['cut_in_seconds'], $data['cut_out_seconds']);
            $data['duration_seconds'] = $clip->duration_seconds;
        } elseif (blank($clip->source_video_url)) {
            $data['cut_in_seconds'] = null;
            $data['cut_out_seconds'] = null;
        } elseif (empty($data['cut_out_seconds'])) {
            $data['cut_in_seconds'] = 30;
            $data['cut_out_seconds'] = 30 + $clip->duration_seconds;
        }

        $data['duration_seconds'] = isset($data['duration_seconds']) ? $data['duration_seconds']
            : ($data['cut_out_seconds'] !== null ? $data['cut_out_seconds'] - $data['cut_in_seconds'] : $clip->duration_seconds);

        if ($data['duration_seconds'] > 65535) {
            throw ValidationException::withMessages(['cut_out_seconds' => 'Izabrani rez je predugačak.']);
        }

        $decision = $data['decision'];
        unset($data['decision']);
        $data['tags'] = $this->tagBuilder->build($clip, $team, $player);
        $data['status'] = $decision === 'approve' ? ClipStatus::Approved : ClipStatus::Declined;
        $oldVideoPath = $clip->video_path;
        $oldPosterPath = $clip->posterPath();
        $newVideoPath = null;
        if ($hasContext && $decision === 'approve') {
            try {
                $newVideoPath = $archive->trimStoredContext($clip, (int) $data['cut_in_seconds'], (int) $data['cut_out_seconds']);
            } catch (ClipArchiveException $exception) {
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
            $data['video_path'] = $newVideoPath;
        } elseif ($decision === 'approve' && ! $clip->video_path && $this->hasMp4Source($clip)) {
            try {
                $newVideoPath = $archive->archiveRemoteMp4($event, $clip->source_video_url, (int) $data['cut_in_seconds'], (int) $data['cut_out_seconds']);
            } catch (ClipArchiveException $exception) {
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
            $data['video_path'] = $newVideoPath;
        }
        try {
            $clip->update($data);
        } catch (\Throwable $exception) {
            $archive->deleteArchivedMedia($newVideoPath);
            throw $exception;
        }
        if ($newVideoPath && $oldVideoPath && $oldVideoPath !== $newVideoPath && $oldVideoPath !== $clip->context_video_path) {
            $archive->deleteArchivedMedia($oldVideoPath);
        }
        if ($newVideoPath && ! $oldVideoPath && $oldPosterPath) {
            Storage::disk('local')->delete($oldPosterPath);
        }

        if ($decision === 'approve') {
            $mimirLogger->record($clip);
        }

        $message = $decision === 'approve' ? 'Klip je odobren i izmene su sačuvane.' : 'Klip je odbijen i izmene su sačuvane.';

        return back()->with('status', $message)->with('open_clip_modal', $clip->id);
    }

    public function decline(Clip $clip): RedirectResponse
    {
        $clip->update(['status' => ClipStatus::Declined]);

        return $this->backToCaller()->with('status', 'Klip je odbijen.')->with('open_clip_modal', $clip->id);
    }

    private function hasMp4Source(Clip $clip): bool
    {
        return filled($clip->source_video_url)
            && str_ends_with(strtolower((string) parse_url($clip->source_video_url, PHP_URL_PATH)), '.mp4');
    }

    /**
     * Return to the previous page, falling back to the clips grid when unknown.
     */
    private function backToCaller(): RedirectResponse
    {
        return redirect()->back(fallback: route('operator.workspace', ['section' => 'clipers-combo']));
    }

    /**
     * @return array<int, string>|null
     */
    private function playersForTeam(Clip $clip, string $team): ?array
    {
        $event = $clip->event;
        $club = $team === $event->home_team ? $event->homeClub() : $event->awayClub();
        $clubId = $club['id'] ?? null;

        return $clubId ? app(SportsDataClient::class)->clubPlayers((int) $clubId) : null;
    }
}

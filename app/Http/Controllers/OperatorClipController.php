<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Models\Clip;
use App\Services\ClipArchiveService;
use App\Services\ClipProxyPreviewService;
use App\Services\ClipTagBuilder;
use App\Services\FinalHighlightStorage;
use App\Services\MimirApprovalLogger;
use App\Services\SportsDataClient;
use App\Services\StreamcutContextService;
use App\Sport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperatorClipController extends Controller
{
    public function __construct(private readonly ClipTagBuilder $tagBuilder, private readonly FinalHighlightStorage $finalHighlights) {}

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

    public function context(Clip $clip, StreamcutContextService $context, ClipProxyPreviewService $proxy): JsonResponse
    {
        try {
            $clip = $context->ensure($clip);
            $preview = $proxy->ensure($clip);
        } catch (ClipArchiveException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'retryable' => str_contains($exception->getMessage(), 'još nije dostupan'),
            ], 409);
        }

        return response()->json([
            'url' => route('operator.clips.proxy.hls', [$clip, 'index.m3u8']),
            'format' => 'hls',
            'cutIn' => ($clip->cut_in_seconds ?? $clip->context_cut_in_seconds) - $preview['cut_offset'],
            'cutOut' => ($clip->cut_out_seconds ?? $clip->context_cut_out_seconds) - $preview['cut_offset'],
            'cutOffset' => $preview['cut_offset'],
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

    public function proxyHls(Clip $clip, string $file, ClipProxyPreviewService $proxy): StreamedResponse
    {
        abort_unless(preg_match('/^(?:index\.m3u8|segment-\d{5}\.ts)$/', $file), 404);
        try {
            $preview = $proxy->ensure($clip);
        } catch (ClipArchiveException $exception) {
            abort(404);
        }
        $path = dirname($preview['path']).'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $file === 'index.m3u8' ? 'application/vnd.apple.mpegurl' : 'video/mp2t',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function streamHls(Clip $clip, ?string $path, string $file): StreamedResponse
    {
        abort_unless($path
            && preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f-]+/index\.m3u8$~i', $path)
            && preg_match('/^(?:index\.m3u8|segment-\d{5}\.ts)$/', $file), 404);
        $filePath = dirname($path).'/'.$file;
        abort_unless(Storage::disk('local')->exists($filePath), 404);

        if ($file === 'index.m3u8') {
            $version = substr(sha1($path), 0, 16);

            return response()->stream(function () use ($filePath, $version): void {
                $playlist = Storage::disk('local')->get($filePath);
                echo preg_replace('/^(segment-\d{5}\.ts)$/m', '$1?v='.$version, $playlist);
            }, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return Storage::disk('local')->response($filePath, null, [
            'Content-Type' => $file === 'index.m3u8' ? 'application/vnd.apple.mpegurl' : 'video/mp2t',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function streamVideo(Request $request, Clip $clip, ?string $path): StreamedResponse
    {
        $remote = $this->finalHighlights->isRemotePath($path);
        if ($remote) {
            abort_unless(preg_match('~^final_highlights/events/event-'.$clip->event_id.'/clip-'.$clip->id.'/final-[0-9a-f]{16}\.mp4$~', $path), 404);
            try {
                $size = $this->finalHighlights->size($path);
            } catch (ClipArchiveException) {
                abort(503, 'Video trenutno nije dostupan.');
            }
        } else {
            abort_unless($path && preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\.mp4$~i', $path)
                && Storage::disk('local')->exists($path), 404);
            $size = Storage::disk('local')->size($path);
        }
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

        if ($remote) {
            return response()->stream(function () use ($path, $start, $end): void {
                $this->finalHighlights->stream($path, $start, $end);
            }, $status, $headers);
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
        $team = $request->validate([
            'team' => ['required', Rule::in($clip->reviewTeamNames())],
        ])['team'];

        $players = $this->playersForTeam($clip, $team);

        if ($players === null) {
            return response()->json(['message' => 'Spisak igrača trenutno nije dostupan.'], 503);
        }

        return response()->json(['players' => $players]);
    }

    public function tags(Request $request, Clip $clip): JsonResponse
    {
        $data = $request->validate([
            'team' => ['required', Rule::in($clip->reviewTeamNames())],
            'player' => ['nullable', 'string', 'max:255'],
        ]);

        $savedSelection = $clip->team_name === $data['team']
            && $clip->player_name === ($data['player'] ?? null);
        if (filled($data['player'] ?? null) && ! $savedSelection) {
            $players = $this->playersForTeam($clip, $data['team']);

            if ($players === null) {
                return response()->json(['message' => 'Podaci o igraču trenutno nisu dostupni.'], 503);
            }

            if (! in_array($data['player'], $players, true)) {
                throw ValidationException::withMessages(['player' => 'Izaberite igrača iz odabranog tima.']);
            }
        }

        $tags = $this->tagBuilder->build($clip, $data['team'], $data['player'] ?? null);

        return response()->json(['tags' => $tags, 'groups' => ClipTagBuilder::groups($tags)]);
    }

    public function approve(Clip $clip, ClipArchiveService $archive, StreamcutContextService $context, MimirApprovalLogger $mimirLogger): RedirectResponse
    {
        if (str_ends_with((string) $clip->video_path, '.m3u8')) {
            try {
                $clip = $context->ensure($clip);
                $localPath = $archive->trimStoredContext($clip, $clip->context_cut_in_seconds, $clip->context_cut_out_seconds);
                $path = $this->finalHighlights->publish($clip, $localPath);
            } catch (ClipArchiveException $exception) {
                if (isset($localPath)) {
                    $archive->deleteArchivedMedia($localPath);
                }
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
            $oldPath = $clip->video_path;
            try {
                $clip->update(['video_path' => $path, 'status' => ClipStatus::Approved]);
            } catch (\Throwable $exception) {
                $archive->deleteArchivedMedia($path);
                if ($path !== $localPath) {
                    $archive->deleteArchivedMedia($localPath);
                }
                throw $exception;
            }
            if ($path !== $localPath) {
                $archive->deleteArchivedMedia($localPath);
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
                $localPath = $archive->archiveRemoteMp4($clip->event, $clip->source_video_url, $start, $end);
                $path = $this->finalHighlights->publish($clip, $localPath);
            } catch (ClipArchiveException $exception) {
                if (isset($localPath)) {
                    $archive->deleteArchivedMedia($localPath);
                }
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
        }
        try {
            $clip->update(['status' => ClipStatus::Approved, 'video_path' => $path ?? $clip->video_path]);
        } catch (\Throwable $exception) {
            $archive->deleteArchivedMedia($path);
            if (isset($localPath) && $path !== $localPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            throw $exception;
        }
        if ($path && isset($localPath) && $path !== $localPath) {
            $archive->deleteArchivedMedia($localPath);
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
            'type' => ['required', Rule::enum(ClipType::class)->only([
                ...ClipType::forSport($event->sport),
                ...ClipType::operatorTypes($event->sport),
            ])],
            'team_name' => ['required', Rule::in($clip->reviewTeamNames())],
            'player_name' => ['nullable', 'string', 'max:255'],
            'minute' => ['nullable', 'integer', 'between:0,130'],
            'home_score_at_clip' => ['nullable', 'integer', 'between:0,'.($event->sport === Sport::Basketball ? 255 : 99)],
            'away_score_at_clip' => ['nullable', 'integer', 'between:0,'.($event->sport === Sport::Basketball ? 255 : 99)],
            'rating' => ['required', 'integer', 'between:1,10'],
            'cut_in_seconds' => ['nullable', 'integer', 'min:0', 'required_with:cut_out_seconds'],
            'cut_out_seconds' => ['nullable', 'integer', 'min:1', 'gt:cut_in_seconds', 'required_with:cut_in_seconds'],
            'pivot_milliseconds' => ['nullable', 'integer', 'min:0', 'max:65535000'],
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
        } elseif (($clip->video_path && (str_starts_with($clip->video_path, 'approved-clips/') || $this->finalHighlights->isRemotePath($clip->video_path))) || $clip->isUnarchivedLiveCut()) {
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
        if (isset($data['pivot_milliseconds']) && $data['pivot_milliseconds'] > $data['duration_seconds'] * 1000) {
            throw ValidationException::withMessages(['pivot_milliseconds' => 'Pivot mora biti unutar izabranog klipa.']);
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
                $localPath = $archive->trimStoredContext($clip, (int) $data['cut_in_seconds'], (int) $data['cut_out_seconds']);
                $newVideoPath = $this->finalHighlights->publish($clip, $localPath);
            } catch (ClipArchiveException $exception) {
                if (isset($localPath)) {
                    $archive->deleteArchivedMedia($localPath);
                }
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
            $data['video_path'] = $newVideoPath;
        } elseif ($decision === 'approve' && ! $clip->video_path && $this->hasMp4Source($clip)) {
            try {
                $localPath = $archive->archiveRemoteMp4($event, $clip->source_video_url, (int) $data['cut_in_seconds'], (int) $data['cut_out_seconds']);
                $newVideoPath = $this->finalHighlights->publish($clip, $localPath);
            } catch (ClipArchiveException $exception) {
                if (isset($localPath)) {
                    $archive->deleteArchivedMedia($localPath);
                }
                throw ValidationException::withMessages(['cut_out_seconds' => $exception->getMessage()]);
            }
            $data['video_path'] = $newVideoPath;
        }
        try {
            $clip->update($data);
        } catch (\Throwable $exception) {
            $archive->deleteArchivedMedia($newVideoPath);
            if (isset($localPath) && $newVideoPath !== $localPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            throw $exception;
        }
        if ($newVideoPath && isset($localPath) && $newVideoPath !== $localPath) {
            $archive->deleteArchivedMedia($localPath);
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

    public function updateMetadata(Request $request, Clip $clip, ClipArchiveService $archive): JsonResponse
    {
        $event = $clip->event;
        $data = $request->validate([
            'type' => ['required', Rule::enum(ClipType::class)->only([
                ...ClipType::forSport($event->sport),
                ...ClipType::operatorTypes($event->sport),
            ])],
            'team_name' => ['required', Rule::in($clip->reviewTeamNames())],
            'player_name' => ['nullable', 'string', 'max:255'],
            'rating' => ['required', 'integer', 'between:1,10'],
            'trim_in_seconds' => ['sometimes', 'required', 'numeric', 'min:0', 'required_with:trim_out_seconds'],
            'trim_out_seconds' => ['sometimes', 'required', 'numeric', 'gt:trim_in_seconds', 'required_with:trim_in_seconds'],
            'pivot_milliseconds' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535000'],
        ]);

        $trimRequested = isset($data['trim_in_seconds'], $data['trim_out_seconds']);
        if ($trimRequested) {
            $trimIn = round((float) $data['trim_in_seconds'], 2);
            $trimOut = round((float) $data['trim_out_seconds'], 2);
            if ($clip->status !== ClipStatus::Approved
                || (! $clip->video_path && ! $this->hasMp4Source($clip))
                || ($clip->video_path && str_ends_with($clip->video_path, '.m3u8'))
                || $trimOut <= $trimIn || $trimOut > $clip->duration_seconds) {
                throw ValidationException::withMessages(['trim_out_seconds' => 'Izaberite rez unutar sačuvanog finalnog videa.']);
            }
            $duration = round($trimOut - $trimIn, 2);
            if (isset($data['pivot_milliseconds']) && $data['pivot_milliseconds'] > $duration * 1000) {
                throw ValidationException::withMessages(['pivot_milliseconds' => 'Pivot mora biti unutar izabranog reza.']);
            }
        } elseif (isset($data['pivot_milliseconds']) && $data['pivot_milliseconds'] > $clip->duration_seconds * 1000) {
            throw ValidationException::withMessages(['pivot_milliseconds' => 'Pivot mora biti unutar klipa.']);
        }

        $data['player_name'] = filled($data['player_name'] ?? null) ? trim($data['player_name']) : null;
        $data['tags'] = $this->tagBuilder->build($clip, $data['team_name'], $data['player_name']);
        unset($data['trim_in_seconds'], $data['trim_out_seconds']);

        $oldVideoPath = $clip->video_path;
        $newVideoPath = null;
        $localPath = null;
        if ($trimRequested && (! $oldVideoPath || $trimIn > 0 || $trimOut < $clip->duration_seconds)) {
            try {
                $localPath = $oldVideoPath
                    ? $archive->trimFinishedClip($clip, $trimIn, $trimOut)
                    : $archive->archiveRemoteMp4($event, $clip->source_video_url,
                        (int) ($clip->cut_in_seconds ?? 0) + $trimIn,
                        (int) ($clip->cut_in_seconds ?? 0) + $trimOut);
                $newVideoPath = $this->finalHighlights->publish($clip, $localPath);
                $data['video_path'] = $newVideoPath;
                $data['duration_seconds'] = (int) ceil($duration);
                if ($this->hasMp4Source($clip) && $clip->cut_in_seconds !== null) {
                    $data['cut_in_seconds'] = (int) floor($clip->cut_in_seconds + $trimIn);
                    $data['cut_out_seconds'] = (int) ceil($clip->cut_in_seconds + $trimOut);
                }
            } catch (ClipArchiveException $exception) {
                $archive->deleteArchivedMedia($localPath);
                throw ValidationException::withMessages(['trim_out_seconds' => $exception->getMessage()]);
            } catch (\Throwable $exception) {
                $archive->deleteArchivedMedia($localPath);
                throw $exception;
            }
        }

        try {
            $clip->update($data);
        } catch (\Throwable $exception) {
            $archive->deleteArchivedMedia($newVideoPath);
            if ($localPath !== $newVideoPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            throw $exception;
        }
        if ($newVideoPath) {
            if ($localPath !== $newVideoPath) {
                $archive->deleteArchivedMedia($localPath);
            }
            if ($oldVideoPath && $oldVideoPath !== $clip->context_video_path
                && ! Clip::query()->where('video_path', $oldVideoPath)->orWhere('context_video_path', $oldVideoPath)->exists()) {
                try {
                    $archive->deleteArchivedMedia($oldVideoPath);
                } catch (\Throwable $exception) {
                    Log::warning('clip.trim_old_media_cleanup_failed', ['clip_id' => $clip->id, 'exception' => $exception]);
                }
            }
        }

        return response()->json(['message' => $newVideoPath ? 'Klip je skraćen i sačuvan.' : 'Podaci o klipu su sačuvani.']);
    }

    public function destroy(Clip $clip, ClipArchiveService $archive): JsonResponse
    {
        $paths = array_unique(array_filter([$clip->video_path, $clip->context_video_path]));
        $clip->delete();
        $mediaCleanupFailed = false;

        foreach ($paths as $path) {
            if (! $this->isClipArchivePath($clip, $path)
                || Clip::query()->where('video_path', $path)->orWhere('context_video_path', $path)->exists()) {
                continue;
            }

            try {
                $archive->deleteArchivedMedia($path);
            } catch (\Throwable $exception) {
                $mediaCleanupFailed = true;
                Log::warning('clip.delete_media_failed', [
                    'clip_id' => $clip->id,
                    'path' => $path,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return response()->json([
            'message' => $mediaCleanupFailed
                ? 'Klip je obrisan, ali video fajl nije mogao da se ukloni.'
                : 'Klip je obrisan.',
        ]);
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

    private function isClipArchivePath(Clip $clip, string $path): bool
    {
        if ($this->finalHighlights->isRemotePath($path)) {
            return str_starts_with($path, "final_highlights/events/event-{$clip->event_id}/clip-{$clip->id}/");
        }

        return preg_match('~^approved-clips/'.$clip->event_id.'/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}(?:\.mp4|/index\.m3u8)$~i', $path) === 1;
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
        $club = match ($clip->teamSide($team)) {
            'home' => $event->homeClub(),
            'away' => $event->awayClub(),
            default => null,
        };
        $clubId = $club['id'] ?? null;

        return $clubId ? app(SportsDataClient::class)->clubPlayers((int) $clubId) : null;
    }
}

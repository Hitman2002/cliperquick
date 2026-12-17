<?php

namespace App\Services;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Exceptions\StreamcutConflictException;
use App\Jobs\ArchiveStreamcutContext;
use App\Jobs\RecoverStreamcutHighlight;
use App\Jobs\ResolveStreamcutPlayerDisplayName;
use App\Models\Clip;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class StreamcutCallbackService
{
    private const WAITING_FOR_MEDIA = 'Dodatni snimak posle klipa još nije dostupan.';

    public function __construct(private readonly ClipArchiveService $archive) {}

    /** @param array<string, mixed> $payload */
    public function receive(Event $event, array $payload, string $deliveryId): array
    {
        return DB::transaction(function () use ($event, $payload, $deliveryId): array {
            $jobId = $payload['jobId'];
            $seq = (int) $payload['seq'];
            $now = now();
            $job = DB::table('streamcut_jobs')->where('id', $jobId)->lockForUpdate()->first();
            if ($job && (int) $job->event_id !== $event->id) {
                throw new StreamcutConflictException('Ovaj Streamcut posao je već povezan sa drugim događajem.');
            }
            if (! $job) {
                DB::table('streamcut_jobs')->insert([
                    'id' => $jobId,
                    'event_id' => $event->id,
                    'last_seq' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $matchId = data_get($payload, 'match.sportEventId');
            if ($matchId) {
                if ($event->streamcut_sport_event_id && $event->streamcut_sport_event_id !== $matchId) {
                    throw new StreamcutConflictException('ID utakmice ne odgovara događaju na callback URL-u.');
                }
                if ($job?->sport_event_id && $job->sport_event_id !== $matchId) {
                    throw new StreamcutConflictException('ID utakmice se promenio za isti Streamcut posao.');
                }
                if (! $event->streamcut_sport_event_id) {
                    $event->update(['streamcut_sport_event_id' => $matchId]);
                }
                DB::table('streamcut_jobs')->where('id', $jobId)->update(['sport_event_id' => $matchId]);
            }

            $inserted = DB::table('streamcut_deliveries')->insertOrIgnore([
                'id' => $deliveryId,
                'event_id' => $event->id,
                'job_id' => $jobId,
                'seq' => $seq,
                'event_name' => $payload['event'],
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'received_at' => $now,
            ]);
            if (! $inserted) {
                return ['received' => true, 'duplicate' => true];
            }

            if (! $job || $seq > (int) $job->last_seq) {
                DB::table('streamcut_jobs')->where('id', $jobId)->update([
                    'last_seq' => $seq,
                    'stage' => $payload['stage'] ?? $job?->stage,
                    'status' => $payload['status'] ?? $job?->status,
                    'last_error' => $payload['error'] ?? $job?->last_error,
                    'updated_at' => $now,
                ]);
            }

            $eventName = $payload['event'];
            $processed = 0;
            if (in_array($eventName, ['highlights.provisional', 'highlights.final', 'job.done'], true)) {
                $highlights = $payload['highlights'] ?? [];
                usort($highlights, fn (array $a, array $b): int => $this->variantOrder($a['variant']) <=> $this->variantOrder($b['variant']));
                foreach ($highlights as $highlight) {
                    if ($this->receiveHighlight($event, $jobId, $seq, $eventName, $highlight, $payload['sentAt'])) {
                        $processed++;
                    }
                }
                foreach ($highlights as $highlight) {
                    if ($highlight['variant'] === 'main') {
                        $this->retryGroupReplays($event, $jobId, $highlight['groupId']);
                    }
                }
                if ($eventName === 'job.done') {
                    $present = array_map(fn (array $highlight): string => $this->key($jobId, $highlight['id']), $highlights);
                    $missing = DB::table('streamcut_highlights')->where('job_id', $jobId)
                        ->whereNotIn('highlight_key', $present)->where('seq', '<', $seq)->get();
                    foreach ($missing as $row) {
                        $this->removeHighlight($event, $jobId, $seq, $row->external_id);
                    }
                }
            } elseif ($eventName === 'highlights.replaced') {
                foreach ($payload['removed'] ?? [] as $externalId) {
                    $this->removeHighlight($event, $jobId, $seq, $externalId);
                    $processed++;
                }
            }

            return ['received' => true, 'duplicate' => false, 'processed' => $processed];
        });
    }

    public function recover(int $highlightId): bool
    {
        return DB::transaction(function () use ($highlightId): bool {
            $row = DB::table('streamcut_highlights')->where('id', $highlightId)->lockForUpdate()->first();
            if (! $row || $row->state !== 'needs_media' || $row->archive_error !== self::WAITING_FOR_MEDIA) {
                return true;
            }

            $event = Event::find($row->event_id);
            $highlight = json_decode($row->payload, true);
            if (! $event || ! is_array($highlight)) {
                return true;
            }

            $this->receiveHighlight($event, $row->job_id, (int) $row->seq, 'highlights.final', $highlight, now()->toIso8601String(), true);
            $updated = DB::table('streamcut_highlights')->where('id', $highlightId)->first();
            if ($updated->state === 'final' && $updated->variant === 'main') {
                $this->retryGroupReplays($event, $row->job_id, $updated->group_id);
            }

            return $updated->state !== 'needs_media' || $updated->archive_error !== self::WAITING_FOR_MEDIA;
        });
    }

    /** @param array<string, mixed> $highlight */
    private function receiveHighlight(Event $event, string $jobId, int $seq, string $eventName, array $highlight, string $sentAt, bool $retry = false): bool
    {
        $key = $this->key($jobId, $highlight['id']);
        $row = DB::table('streamcut_highlights')->where('highlight_key', $key)->lockForUpdate()->first();
        if ($row && ($seq < (int) $row->seq || ($seq === (int) $row->seq && ! $retry))) {
            return false;
        }
        if ($row && $row->state === 'final' && $row->clip_id && $eventName !== 'highlights.provisional'
            && json_decode($row->payload, true) == $highlight) {
            DB::table('streamcut_highlights')->where('id', $row->id)->update(['seq' => $seq, 'updated_at' => now()]);

            return true;
        }

        $isFinal = $eventName !== 'highlights.provisional';
        $moment = $highlight['moments'][0] ?? null;
        if ($isFinal && $highlight['variant'] === 'replay' && ! $moment) {
            $main = DB::table('streamcut_highlights')->where('job_id', $jobId)
                ->where('group_id', $highlight['groupId'])->where('variant', 'main')
                ->where('state', 'final')->first();
            $moment = $main ? (json_decode($main->payload, true)['moments'][0] ?? null) : null;
        }

        $state = $isFinal ? 'final' : 'provisional';
        $error = null;
        $videoPath = null;
        if ($isFinal && ($highlight['moments'][0]['final'] ?? true) === false) {
            $state = 'uncut';
        } elseif ($isFinal && $highlight['variant'] === 'replay' && ! $moment) {
            $state = 'awaiting_context';
        } elseif ($isFinal) {
            $inUtc = $highlight['inUtc'] ?? null;
            $outUtc = $highlight['outUtc'] ?? null;
            if (! $inUtc || ! $outUtc) {
                $state = 'needs_media';
                $error = 'Callback nema inUtc/outUtc. Uključite time.utc u Streamcut poslu.';
            } else {
                try {
                    $videoPath = $this->archive->archiveHlsInterval(
                        $event, CarbonImmutable::parse($inUtc), CarbonImmutable::parse($outUtc)
                    )['path'];
                } catch (ClipArchiveException $exception) {
                    $state = 'needs_media';
                    $error = $exception->getMessage();
                }
            }
        }

        $values = [
            'event_id' => $event->id,
            'job_id' => $jobId,
            'external_id' => $highlight['id'],
            'group_id' => $highlight['groupId'],
            'variant' => $highlight['variant'],
            'seq' => $seq,
            'state' => $state,
            'payload' => json_encode($highlight, JSON_THROW_ON_ERROR),
            'archive_error' => $error,
            'updated_at' => now(),
        ];
        if ($row) {
            DB::table('streamcut_highlights')->where('id', $row->id)->update($values);
            $rowId = $row->id;
        } else {
            $rowId = DB::table('streamcut_highlights')->insertGetId([
                ...$values, 'highlight_key' => $key, 'created_at' => now(),
            ]);
        }

        if ($state !== 'final') {
            if ($state === 'needs_media' && $error === self::WAITING_FOR_MEDIA) {
                RecoverStreamcutHighlight::dispatch($rowId)
                    ->onConnection('streamcut_context')
                    ->delay(now()->addSeconds(15));
            }
            if ($row?->clip_id && $state !== 'provisional') {
                Clip::find($row->clip_id)?->update(['status' => ClipStatus::Declined]);
            }

            return true;
        }

        $data = $this->clipData($event, $highlight, $moment, $sentAt, $videoPath);
        $clip = $row?->clip_id ? Clip::find($row->clip_id) : null;
        if ($clip) {
            $oldPath = $clip->video_path;
            $oldContextPath = $clip->context_video_path;
            $clip->update([
                ...$data, 'status' => ClipStatus::Pending,
                'context_video_path' => null,
                'context_cut_in_seconds' => null,
                'context_cut_out_seconds' => null,
                'context_after_seconds' => null,
                'cut_in_seconds' => null,
                'cut_out_seconds' => null,
            ]);
            if ($oldPath && str_starts_with($oldPath, 'approved-clips/')) {
                DB::afterCommit(fn () => $this->archive->deleteArchivedMedia($oldPath));
            }
            if ($oldContextPath && $oldContextPath !== $oldPath) {
                DB::afterCommit(fn () => $this->archive->deleteArchivedMedia($oldContextPath));
            }
        } else {
            $clip = $event->clips()->create([...$data, 'status' => ClipStatus::Pending]);
            DB::table('streamcut_highlights')->where('id', $rowId)->update(['clip_id' => $clip->id]);
        }

        if (filled($clip->player_name) && filled($clip->team_name)) {
            ResolveStreamcutPlayerDisplayName::dispatch($clip->id, $clip->player_name)
                ->onConnection('streamcut_context')
                ->afterCommit();
        }

        ArchiveStreamcutContext::dispatch($clip->id)
            ->onConnection('streamcut_context')
            ->delay(CarbonImmutable::parse($highlight['outUtc'])->addSeconds($event->fineCutAfterSeconds() + 4));

        return true;
    }

    private function retryGroupReplays(Event $event, string $jobId, string $groupId): void
    {
        $replays = DB::table('streamcut_highlights')->where('job_id', $jobId)
            ->where('group_id', $groupId)->where('variant', 'replay')
            ->where('state', 'awaiting_context')->get();
        foreach ($replays as $replay) {
            $this->receiveHighlight($event, $jobId, (int) $replay->seq, 'highlights.final', json_decode($replay->payload, true), now()->toIso8601String(), true);
        }
    }

    private function removeHighlight(Event $event, string $jobId, int $seq, string $externalId): void
    {
        $key = $this->key($jobId, $externalId);
        $row = DB::table('streamcut_highlights')->where('highlight_key', $key)->lockForUpdate()->first();
        if ($row && (int) $row->seq >= $seq) {
            return;
        }
        if ($row) {
            DB::table('streamcut_highlights')->where('id', $row->id)->update([
                'seq' => $seq, 'state' => 'removed', 'archive_error' => null, 'updated_at' => now(),
            ]);
            if ($row->clip_id) {
                Clip::find($row->clip_id)?->update(['status' => ClipStatus::Declined]);
            }
        } else {
            DB::table('streamcut_highlights')->insert([
                'event_id' => $event->id, 'job_id' => $jobId, 'highlight_key' => $key,
                'external_id' => $externalId, 'seq' => $seq, 'state' => 'removed',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @param array<string, mixed> $highlight
     * @param  array<string, mixed>|null  $moment
     * @return array<string, mixed>
     */
    private function clipData(Event $event, array $highlight, ?array $moment, string $sentAt, string $videoPath): array
    {
        $kind = $moment['kind'] ?? null;
        $type = match ($kind) {
            'goal' => ClipType::Goal,
            'disallowed_goal' => ClipType::DisallowedGoal,
            'shot_saved' => ClipType::Save,
            'shot_off_target' => ClipType::ShotOffTarget,
            'shot_blocked' => ClipType::ShotBlocked,
            'var' => ClipType::Var,
            'red_card' => ClipType::RedCard,
            default => ClipType::Chance,
        };
        $side = data_get($moment, 'team.side');
        $clock = $moment['clock'] ?? null;
        $minute = is_string($clock) && preg_match('/^(\d+)/', $clock, $matches) ? min(130, (int) $matches[1]) : null;
        if ($event->scoreboard_sync_frame_utc !== null && $event->scoreboard_sync_seconds !== null && isset($highlight['inUtc'])) {
            $scoreboardSeconds = $event->scoreboard_sync_seconds
                + CarbonImmutable::parse($highlight['inUtc'])->getTimestamp()
                - $event->scoreboard_sync_frame_utc->getTimestamp();
            if ($scoreboardSeconds >= 0 && $scoreboardSeconds <= 130 * 60) {
                $minute = intdiv($scoreboardSeconds, 60);
            }
        }
        $score = $moment['scoreAfter'] ?? null;
        $duration = (float) $highlight['outSec'] - (float) $highlight['inSec'];

        return [
            'type' => $type,
            'is_replay' => $highlight['variant'] === 'replay',
            'team_name' => data_get($moment, 'team.name') ?: ($side === 'home' ? $event->home_team : ($side === 'away' ? $event->away_team : null)),
            'player_name' => data_get($moment, 'players.0.name'),
            'minute' => $minute,
            'home_score_at_clip' => $score['home'] ?? null,
            'away_score_at_clip' => $score['away'] ?? null,
            'rating' => max(1, min(10, (int) round(((float) ($highlight['score'] ?? 0)) * 10))),
            'duration_seconds' => max(1, min(65535, (int) ceil($duration))),
            'video_path' => $videoPath,
            'source_video_url' => $event->stream_url,
            'occurred_at' => $highlight['inUtc'] ?? $sentAt,
            'tags' => [
                ['key' => 'streamcut_group', 'label' => 'Grupa', 'value' => $highlight['groupId']],
                ['key' => 'streamcut_variant', 'label' => 'Verzija', 'value' => $highlight['variant']],
            ],
        ];
    }

    private function key(string $jobId, string $externalId): string
    {
        return hash('sha256', $jobId."\0".$externalId);
    }

    private function variantOrder(string $variant): int
    {
        return match ($variant) {
            'main' => 0,
            'short' => 1,
            default => 2,
        };
    }
}

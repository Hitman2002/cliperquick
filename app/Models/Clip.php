<?php

namespace App\Models;

use App\ClipStatus;
use App\ClipType;
use App\Services\ClipTimelineChanged;
use Database\Factories\ClipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'event_id',
    'type',
    'status',
    'is_replay',
    'team_name',
    'player_name',
    'minute',
    'home_score_at_clip',
    'away_score_at_clip',
    'rating',
    'tags',
    'duration_seconds',
    'pivot_milliseconds',
    'video_path',
    'processing_error',
    'source_video_url',
    'context_video_path',
    'context_cut_in_seconds',
    'context_cut_out_seconds',
    'context_after_seconds',
    'cut_in_seconds',
    'cut_out_seconds',
    'cut_in_milliseconds',
    'cut_out_milliseconds',
    'cut_end_epoch_milliseconds',
    'occurred_at',
])]
class Clip extends Model
{
    /** @use HasFactory<ClipFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(function (Clip $clip): void {
            event(new ClipTimelineChanged($clip->event_id));
        });

        static::deleted(function (Clip $clip): void {
            event(new ClipTimelineChanged($clip->event_id));
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ClipType::class,
            'status' => ClipStatus::class,
            'is_replay' => 'boolean',
            'pivot_milliseconds' => 'integer',
            'tags' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function streamcutHighlight(): HasOne
    {
        return $this->hasOne(StreamcutHighlight::class);
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $allowedEventIds = $user->allowedEventIds();
        if ($allowedEventIds !== [] || in_array($user->role, ['operator', 'stream_operator'], true)) {
            $query->whereIn('event_id', $allowedEventIds);
        }
    }

    /** @return array<int, string> */
    public function reviewTeamNames(): array
    {
        return array_values(array_unique(array_filter([
            $this->event->home_team,
            $this->event->away_team,
            $this->team_name,
        ], fn (?string $name): bool => filled($name))));
    }

    public function teamSide(string $team): ?string
    {
        if ($team === $this->event->home_team) {
            return 'home';
        }

        if ($team === $this->event->away_team) {
            return 'away';
        }

        if ($team === $this->team_name) {
            $highlight = $this->streamcutHighlight;
            $side = data_get($highlight?->payload, 'moments.0.team.side');
            if ($side === null && $highlight?->variant === 'replay') {
                $main = StreamcutHighlight::query()
                    ->where('job_id', $highlight->job_id)
                    ->where('group_id', $highlight->group_id)
                    ->where('variant', 'main')
                    ->first();
                $side = data_get($main?->payload, 'moments.0.team.side');
            }

            return in_array($side, ['home', 'away'], true) ? $side : null;
        }

        return null;
    }

    #[Scope]
    protected function mainReplayOrManual(Builder $query): void
    {
        $query->where(fn (Builder $clips) => $clips
            ->whereDoesntHave('streamcutHighlight')
            ->orWhereHas('streamcutHighlight', fn (Builder $highlights) => $highlights->whereIn('variant', ['main', 'replay'])));
    }

    /**
     * Scope a query to only include clips for the given real-world team name.
     */
    #[Scope]
    protected function forTeam(Builder $query, ?string $team): void
    {
        if (filled($team)) {
            $query->where('team_name', $team);
        }
    }

    /**
     * Scope a query to only include clips of the given type.
     */
    #[Scope]
    protected function ofType(Builder $query, ?string $type): void
    {
        if (filled($type)) {
            $query->where('type', $type);
        }
    }

    /**
     * Scope a query to only include clips rated at or above the given threshold.
     */
    #[Scope]
    protected function minRating(Builder $query, ?int $rating): void
    {
        if (filled($rating)) {
            $query->where('rating', '>=', $rating);
        }
    }

    /**
     * Scope a query to clips whose player name or match teams match the search term.
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $query->where(fn (Builder $q) => $q->where('player_name', 'like', "%{$term}%")
            ->orWhereHas('event', fn (Builder $eventQuery) => $eventQuery
                ->where('home_team', 'like', "%{$term}%")
                ->orWhere('away_team', 'like', "%{$term}%")));
    }

    public function title(): string
    {
        if ($this->type === ClipType::Kickoff) {
            return "{$this->event->home_team} - {$this->event->away_team}";
        }

        return $this->player_name ?? $this->type->label();
    }

    public function highlightTitle(): string
    {
        $title = $this->title();
        if ($this->type === ClipType::Kickoff) {
            return $title;
        }

        $team = $this->teamAbbreviation();
        $minute = $this->minute ?? $this->streamMinute();
        $displayMinute = $minute !== null && $minute > 90 && $minute <= 120 && ! $this->event->went_to_extra_time
            ? '90+'.($minute - 90)
            : $minute;

        return $title.($team ? " ({$team})" : '').($displayMinute !== null ? " {$displayMinute}'" : '');
    }

    public function streamMinute(): ?int
    {
        $streamcutSeconds = data_get($this->streamcutHighlight?->payload, 'inSec');
        if (is_numeric($streamcutSeconds) && (float) $streamcutSeconds >= 0) {
            return (int) floor((float) $streamcutSeconds / 60);
        }

        if ($this->cut_in_seconds === null) {
            return null;
        }

        $offset = $this->source_video_url && $this->source_video_url === $this->event?->second_half_mp4_url
            ? 45 * 60 : 0;

        return intdiv($offset + (int) $this->cut_in_seconds, 60);
    }

    private function teamAbbreviation(): ?string
    {
        if (blank($this->team_name)) {
            return null;
        }

        $side = $this->teamSide($this->team_name);
        $abbreviation = match ($side) {
            'home' => $this->event->home_club_abbreviation,
            'away' => $this->event->away_club_abbreviation,
            default => null,
        };
        if (filled($abbreviation)) {
            return $abbreviation;
        }

        $name = trim($this->team_name);
        $known = [
            'manchester united' => 'MUN',
            'manchester city' => 'MCI',
            'newcastle united' => 'NEW',
            'crystal palace' => 'CRY',
            'afc bournemouth' => 'BOU',
            'tottenham hotspur' => 'TOT',
            'west ham united' => 'WHU',
            'wolverhampton wanderers' => 'WOL',
            'nottingham forest' => 'NFO',
        ];

        if (isset($known[Str::lower($name)])) {
            return $known[Str::lower($name)];
        }

        $name = preg_replace('/^(?:AFC|FC)\s+/i', '', $name);
        $firstWord = strtok($name, ' ');

        return Str::upper(Str::substr(Str::ascii($firstWord), 0, 3));
    }

    public function typeLabel(): string
    {
        return $this->is_replay && ! str_contains(strtolower($this->type->label()), 'replay')
            ? "{$this->type->label()} (replay)"
            : $this->type->label();
    }

    public function scoreSnapshotLabel(): ?string
    {
        if ($this->home_score_at_clip === null || $this->away_score_at_clip === null) {
            return null;
        }

        return "({$this->home_score_at_clip}-{$this->away_score_at_clip})";
    }

    public function durationLabel(): string
    {
        return sprintf('%d:%02d', intdiv($this->duration_seconds, 60), $this->duration_seconds % 60);
    }

    public function posterPath(): ?string
    {
        if ($this->video_path) {
            if (str_starts_with($this->video_path, 'final_highlights/')) {
                return "approved-clips/{$this->event_id}/clip-{$this->id}/".basename($this->video_path, '.mp4').'.jpg';
            }

            return self::posterPathForVideo($this->video_path);
        }

        $sourcePath = parse_url($this->source_video_url ?? '', PHP_URL_PATH);
        if (! $this->exists || ! $this->event_id || ! is_string($sourcePath)
            || ! str_ends_with(strtolower($sourcePath), '.mp4')
            || $this->cut_in_seconds === null || $this->cut_out_seconds === null) {
            return null;
        }

        return "approved-clips/{$this->event_id}/clip-{$this->id}.jpg";
    }

    public static function posterPathForVideo(?string $videoPath): ?string
    {
        if (! $videoPath || ! str_starts_with($videoPath, 'approved-clips/')) {
            return null;
        }

        if (str_ends_with($videoPath, '/index.m3u8')) {
            return dirname($videoPath).'/poster.jpg';
        }

        return str_ends_with($videoPath, '.mp4') ? substr($videoPath, 0, -4).'.jpg' : null;
    }

    public function isUnarchivedLiveCut(): bool
    {
        return $this->status === ClipStatus::Approved
            && blank($this->video_path)
            && $this->cut_in_seconds !== null
            && filled($this->source_video_url)
            && str_ends_with(strtolower(parse_url($this->source_video_url, PHP_URL_PATH) ?? ''), '.m3u8');
    }

    public function typeBadgeClasses(): string
    {
        return match ($this->type) {
            ClipType::Kickoff => 'bg-slate-100 text-slate-600',
            ClipType::Goal, ClipType::ScoreChange => 'bg-emerald-100 text-emerald-700',
            ClipType::Penalty, ClipType::PenaltyAwarded, ClipType::PenaltyKick, ClipType::PenaltyMissed, ClipType::PenaltyShootout => 'bg-amber-100 text-amber-700',
            ClipType::Foul => 'bg-rose-100 text-rose-700',
            ClipType::BigChance => 'bg-amber-100 text-amber-700',
            ClipType::Chance => 'bg-sky-100 text-sky-700',
            ClipType::Card, ClipType::RedCard, ClipType::YellowRedCard, ClipType::YellowCard => 'bg-rose-100 text-rose-700',
            ClipType::Save, ClipType::ShotSaved => 'bg-indigo-100 text-indigo-700',
            ClipType::DisallowedGoal => 'bg-orange-100 text-orange-700',
            ClipType::ShotOffTarget, ClipType::ShotOnTarget, ClipType::ShotBlocked => 'bg-sky-100 text-sky-700',
            ClipType::Var, ClipType::VideoAssistantReferee, ClipType::VideoAssistantRefereeOver, ClipType::PossibleDecisionToVar, ClipType::DecisionToVar, ClipType::DecisionToVarOver, ClipType::CanceledDecisionToVar => 'bg-violet-100 text-violet-700',
            ClipType::Point => 'bg-emerald-100 text-emerald-700',
            ClipType::ThreePointer => 'bg-amber-100 text-amber-700',
            ClipType::FreeThrow => 'bg-sky-100 text-sky-700',
            ClipType::Assist => 'bg-indigo-100 text-indigo-700',
            ClipType::Rebound => 'bg-orange-100 text-orange-700',
            ClipType::Block => 'bg-violet-100 text-violet-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }
}

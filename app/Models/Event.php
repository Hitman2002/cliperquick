<?php

namespace App\Models;

use App\EventStatus;
use App\Services\SportsDataClient;
use App\Sport;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'sport',
    'competition',
    'competition_api_id',
    'home_team',
    'away_team',
    'home_club_api_id',
    'away_club_api_id',
    'home_score',
    'away_score',
    'home_penalties',
    'away_penalties',
    'status',
    'went_to_extra_time',
    'kickoff_at',
    'venue_image_path',
    'stream_url',
    'first_half_mp4_url',
    'second_half_mp4_url',
    'stream_id',
    'streamcut_stream_id',
    'streamcut_sport_event_id',
    'streamcut_source_path',
    'streamcut_start_job_id',
    'streamcut_started_at',
    'streamcut_start_attempted_at',
    'streamcut_start_error',
    'streamcut_kickoff_1_sec',
    'streamcut_kickoff_2_sec',
    'streamcut_kickoff_1_utc',
    'streamcut_kickoff_2_utc',
    'scoreboard_sync_frame_utc',
    'scoreboard_sync_seconds',
    'fine_cut_before_seconds',
    'fine_cut_after_seconds',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected $attributes = [
        'sport' => 'football',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sport' => Sport::class,
            'status' => EventStatus::class,
            'went_to_extra_time' => 'boolean',
            'kickoff_at' => 'datetime',
            'streamcut_started_at' => 'datetime',
            'streamcut_start_attempted_at' => 'datetime',
            'streamcut_kickoff_1_sec' => 'decimal:3',
            'streamcut_kickoff_2_sec' => 'decimal:3',
            'scoreboard_sync_frame_utc' => 'datetime',
            'scoreboard_sync_seconds' => 'integer',
        ];
    }

    /**
     * @return HasMany<Clip, $this>
     */
    public function clips(): HasMany
    {
        return $this->hasMany(Clip::class);
    }

    public function operators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_user');
    }

    public function streamcutHighlights(): HasMany
    {
        return $this->hasMany(StreamcutHighlight::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function streamcutStream(): BelongsTo
    {
        return $this->belongsTo(Stream::class, 'streamcut_stream_id');
    }

    public function recordingPath(): string
    {
        return 'event-recordings/'.$this->getKey().'.mp4';
    }

    public function fineCutBeforeSeconds(): int
    {
        return (int) ($this->fine_cut_before_seconds ?? config('streamcut.context_before_seconds', 20));
    }

    public function fineCutAfterSeconds(): int
    {
        return (int) ($this->fine_cut_after_seconds ?? config('streamcut.context_after_seconds', 20));
    }

    /**
     * Scope a query to only include events involving the given team.
     */
    #[Scope]
    protected function forTeam(Builder $query, ?string $team): void
    {
        if (filled($team)) {
            $query->where(fn (Builder $q) => $q->where('home_team', $team)->orWhere('away_team', $team));
        }
    }

    /**
     * Scope a query to only include events kicking off within the given period.
     */
    #[Scope]
    protected function kickingOffBetween(Builder $query, ?string $from, ?string $to): void
    {
        if (filled($from)) {
            $query->where('kickoff_at', '>=', CarbonImmutable::parse($from, 'UTC')->startOfDay());
        }

        if (filled($to)) {
            $query->where('kickoff_at', '<=', CarbonImmutable::parse($to, 'UTC')->endOfDay());
        }
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $allowedEventIds = $user->allowedEventIds();
        if ($allowedEventIds !== [] || in_array($user->role, ['operator', 'stream_operator'], true)) {
            $query->whereKey($allowedEventIds);
        }
    }

    public function hasFinalScore(): bool
    {
        return $this->status === EventStatus::Finished || $this->status === EventStatus::Live;
    }

    public function scoreLabel(): ?string
    {
        if (! $this->hasFinalScore() || $this->home_score === null || $this->away_score === null) {
            return null;
        }

        return "{$this->home_score} - {$this->away_score}";
    }

    public function resultNote(): ?string
    {
        if ($this->home_penalties !== null && $this->away_penalties !== null) {
            return "pen. {$this->home_penalties}-{$this->away_penalties}";
        }

        if ($this->went_to_extra_time) {
            return 'AET';
        }

        return null;
    }

    public function bannerGradient(): string
    {
        $gradients = [
            'from-indigo-500 via-purple-500 to-pink-500',
            'from-blue-500 via-cyan-500 to-teal-400',
            'from-amber-500 via-orange-500 to-rose-500',
            'from-emerald-500 via-teal-500 to-cyan-500',
            'from-fuchsia-500 via-pink-500 to-rose-500',
            'from-slate-700 via-slate-800 to-slate-900',
        ];

        return $gradients[crc32($this->competition) % count($gradients)];
    }

    /**
     * Resolved via the linked API ID when set, otherwise by matching the stored team name.
     *
     * @return array<string, mixed>|null
     */
    public function homeClub(): ?array
    {
        if ($this->sport !== Sport::Football) {
            return null;
        }

        $client = app(SportsDataClient::class);

        return $this->home_club_api_id ? $client->club($this->home_club_api_id) : $client->clubByName($this->home_team);
    }

    /**
     * Resolved via the linked API ID when set, otherwise by matching the stored team name.
     *
     * @return array<string, mixed>|null
     */
    public function awayClub(): ?array
    {
        if ($this->sport !== Sport::Football) {
            return null;
        }

        $client = app(SportsDataClient::class);

        return $this->away_club_api_id ? $client->club($this->away_club_api_id) : $client->clubByName($this->away_team);
    }

    /**
     * Resolved via the linked API ID when set, otherwise by matching the stored competition name.
     *
     * @return array<string, mixed>|null
     */
    public function competitionData(): ?array
    {
        if ($this->sport !== Sport::Football) {
            return null;
        }

        $client = app(SportsDataClient::class);

        return $this->competition_api_id ? $client->competition($this->competition_api_id) : $client->competitionByName($this->competition);
    }

    public function homeClubLogoUrl(): ?string
    {
        return $this->clubImageUrl($this->homeClub());
    }

    public function awayClubLogoUrl(): ?string
    {
        return $this->clubImageUrl($this->awayClub());
    }

    public function competitionIconUrl(): ?string
    {
        return $this->clubImageUrl($this->competitionData());
    }

    public function venueImageUrl(): ?string
    {
        return $this->venue_image_path ? Storage::disk('public')->url($this->venue_image_path) : null;
    }

    /**
     * The API only exposes a stadium name, not a photo, so this is used as a text caption.
     */
    public function stadiumName(): ?string
    {
        return $this->homeClub()['stadium_name'] ?? null;
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function clubImageUrl(?array $data): ?string
    {
        return $data['photo_url'] ?? $data['logo_url'] ?? $data['crest_url'] ?? null;
    }
}

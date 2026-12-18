<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'first_name', 'last_name', 'email', 'password', 'role', 'allowed_event_id', 'company_id', 'permission_starts_at', 'permission_ends_at', 'invitation_pending'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public function canAccessNow(): bool
    {
        return ! $this->invitation_pending
            && ($this->permission_starts_at === null || now()->greaterThanOrEqualTo($this->permission_starts_at))
            && ($this->permission_ends_at === null || now()->lessThanOrEqualTo($this->permission_ends_at));
    }

    public function isWorkspaceUser(): bool
    {
        return in_array($this->role, ['admin', 'operator', 'live_manager', 'stream_operator'], true);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'admin' => 'Administrator',
            'operator' => 'Operator',
            'live_manager' => 'Live Manager',
            'stream_operator' => 'Operator prenosa',
            default => $this->role,
        };
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function assignedEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class);
    }

    public function liveMonitoringEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'live_monitor_assignments')
            ->withPivot('slot')
            ->withTimestamps()
            ->orderByPivot('slot');
    }

    /** @return array<int, int> */
    public function allowedEventIds(): array
    {
        if ($this->role === 'live_manager') {
            return [];
        }

        $eventIds = $this->assignedEvents()->pluck('events.id')->map(fn ($id): int => (int) $id)->all();

        if ($this->allowed_event_id !== null) {
            $eventIds[] = $this->allowed_event_id;
        }

        return array_values(array_unique($eventIds));
    }

    public function hasEventRestriction(): bool
    {
        if ($this->role === 'admin') {
            return false;
        }

        return in_array($this->role, ['operator', 'live_manager', 'stream_operator'], true)
            || $this->allowed_event_id !== null
            || $this->assignedEvents()->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'allowed_event_id' => 'integer',
            'company_id' => 'integer',
            'permission_starts_at' => 'datetime',
            'permission_ends_at' => 'datetime',
            'invitation_pending' => 'boolean',
        ];
    }
}

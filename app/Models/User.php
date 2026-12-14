<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'allowed_event_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
        $eventIds = $this->assignedEvents()->pluck('events.id')->map(fn ($id): int => (int) $id)->all();

        if ($this->allowed_event_id !== null) {
            $eventIds[] = $this->allowed_event_id;
        }

        return array_values(array_unique($eventIds));
    }

    public function hasEventRestriction(): bool
    {
        return in_array($this->role, ['operator', 'stream_operator'], true)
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
        ];
    }
}

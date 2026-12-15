<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

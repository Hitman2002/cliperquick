<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_id', 'channel_id', 'active_channel_key', 'active_event_id', 'status', 'last_operation_id', 'released_at'])]
class MediaEngineAssignment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function recordingSessions(): HasMany
    {
        return $this->hasMany(MediaEngineRecordingSession::class);
    }
}

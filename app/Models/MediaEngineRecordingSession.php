<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['media_engine_assignment_id', 'external_session_id', 'status', 'start_operation_id', 'stop_operation_id', 'started_at', 'stopped_at'])]
class MediaEngineRecordingSession extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(MediaEngineAssignment::class, 'media_engine_assignment_id');
    }
}

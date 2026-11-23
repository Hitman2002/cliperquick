<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MimirStream extends Model
{
    protected $fillable = ['mimir_id', 'url', 'playlist_url', 'event_start'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'test_duration_ms' => 'integer',
            'test_highlights' => 'array',
        ];
    }
}

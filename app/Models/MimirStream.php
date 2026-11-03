<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MimirStream extends Model
{
    protected $fillable = ['mimir_id', 'url', 'playlist_url', 'event_start'];
}

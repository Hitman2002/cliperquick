<?php

use App\Http\Controllers\MimirStreamController;
use App\Http\Controllers\StreamcutCallbackController;
use App\Http\Middleware\EnsureMimirApiKey;
use Illuminate\Support\Facades\Route;

Route::post('/events/{event}/streamcut', StreamcutCallbackController::class)
    ->name('api.events.streamcut');

Route::post('/mimir_stream', MimirStreamController::class)
    ->middleware(['throttle:120,1', EnsureMimirApiKey::class])
    ->name('api.mimir_stream');

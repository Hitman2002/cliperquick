<?php

use App\Http\Controllers\AdminEventController;
use App\Http\Controllers\AdminLiveMonitoringController;
use App\Http\Controllers\AdminOperatorAssignmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MimirTestModeController;
use App\Http\Controllers\OperatorClipController;
use App\Http\Controllers\OperatorEventController;
use App\Http\Controllers\OperatorLiveMonitoringClipsController;
use App\Http\Controllers\OperatorStorageController;
use App\Http\Controllers\OperatorStreamController;
use App\Http\Controllers\OperatorWorkspaceController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ScoreboardSyncController;
use App\Http\Controllers\SportsDataSearchController;
use App\Http\Controllers\StreamcutKickoffController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/operator-background', fn () => response()->file(
    public_path('operator-neon-background.png'),
    ['Cache-Control' => 'private, max-age=31536000, immutable'],
))->name('operator.background');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', fn () => auth()->user()->isWorkspaceUser()
        ? redirect()->route('operator.workspace', ['section' => 'events'])
        : view('dashboard'))->name('dashboard');
    Route::middleware('operator.event-access')->group(function () {
        Route::post('/operator/events', [OperatorEventController::class, 'store'])
            ->middleware('role:admin,operator,live_manager,stream_operator')
            ->name('operator.events.store');
        Route::patch('/operator/events/{event}', [OperatorEventController::class, 'update'])
            ->middleware('role:admin,operator,live_manager,stream_operator')
            ->name('operator.events.update');
        Route::get('/operator/sports-search', SportsDataSearchController::class)
            ->middleware(['role:admin,operator,live_manager,stream_operator', 'throttle:30,1'])
            ->name('operator.sports.search');
        Route::get('/operator/events/{event}', [OperatorEventController::class, 'show'])
            ->middleware('role:admin,operator,live_manager,stream_operator')
            ->name('operator.events.show');
        Route::get('/operator/events/{event}/live-score', [OperatorEventController::class, 'liveScore'])
            ->middleware(['role:operator,live_manager,stream_operator', 'throttle:30,1'])
            ->name('operator.events.live-score');
        Route::get('/operator/events/{event}/recording.mp4', [OperatorEventController::class, 'recording'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.events.recording');
        Route::get('/operator/storage-box/{event}', [OperatorStorageController::class, 'show'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.storage.show');
        Route::get('/operator/events/{event}/players', [OperatorEventController::class, 'players'])
            ->middleware(['role:operator,live_manager,stream_operator', 'throttle:30,1'])
            ->name('operator.events.players');
        Route::post('/operator/events/{event}/streamcut-kickoff', StreamcutKickoffController::class)
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.events.streamcut-kickoff');
        Route::post('/operator/events/{event}/scoreboard-sync', ScoreboardSyncController::class)
            ->middleware(['role:operator,live_manager,stream_operator', 'throttle:10,1'])
            ->name('operator.events.scoreboard-sync');
        Route::post('/operator/events/{event}/clips', [OperatorEventController::class, 'storeClip'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.events.clips.store');
        Route::get('/operator/events/{event}/clips/{clip}/status', [OperatorEventController::class, 'clipStatus'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.events.clips.status');
        Route::post('/operator/streams', [OperatorStreamController::class, 'store'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.streams.store');
        Route::get('/operator/clips/{clip}', [OperatorClipController::class, 'show'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.show');
        Route::get('/operator/clips/{clip}/video', [OperatorClipController::class, 'video'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.video');
        Route::get('/operator/clips/{clip}/video/{file}', [OperatorClipController::class, 'videoHls'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.video.hls');
        Route::get('/operator/clips/{clip}/poster', [OperatorClipController::class, 'poster'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.poster');
        Route::post('/operator/clips/{clip}/context', [OperatorClipController::class, 'context'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.context');
        Route::get('/operator/clips/{clip}/context-video', [OperatorClipController::class, 'contextVideo'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.context.video');
        Route::get('/operator/clips/{clip}/context-video/{file}', [OperatorClipController::class, 'contextHls'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.context.hls');
        Route::get('/operator/clips/{clip}/proxy-video/{file}', [OperatorClipController::class, 'proxyHls'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.proxy.hls');
        Route::get('/operator/clips/{clip}/players', [OperatorClipController::class, 'players'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.players');
        Route::get('/operator/clips/{clip}/tags', [OperatorClipController::class, 'tags'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.tags');
        Route::patch('/operator/clips/{clip}', [OperatorClipController::class, 'update'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.update');
        Route::patch('/operator/clips/{clip}/metadata', [OperatorClipController::class, 'updateMetadata'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.metadata.update');
        Route::delete('/operator/clips/{clip}', [OperatorClipController::class, 'destroy'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.destroy');
        Route::patch('/operator/clips/{clip}/approve', [OperatorClipController::class, 'approve'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.approve');
        Route::patch('/operator/clips/{clip}/decline', [OperatorClipController::class, 'decline'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.clips.decline');
        Route::get('/operator/live-monitoring/clips', OperatorLiveMonitoringClipsController::class)
            ->middleware('role:admin,live_manager')
            ->name('operator.live-monitoring.clips');
        Route::get('/operator/{section?}', OperatorWorkspaceController::class)
            ->middleware('role:admin,operator,live_manager,stream_operator')
            ->where('section', 'events|clipers-combo|storage-box|streams|profile|settings|live-monitoring')
            ->name('operator.workspace');
        Route::patch('/operator/settings/mimir-test-mode', [MimirTestModeController::class, 'update'])
            ->middleware('role:operator,live_manager,stream_operator')
            ->name('operator.settings.mimir-test-mode.update');
    });
    Route::get('/admin', [AdminEventController::class, 'index'])->middleware('role:admin')->name('admin');
    Route::get('/admin/events/create', [AdminEventController::class, 'create'])
        ->middleware('role:admin')
        ->name('admin.events.create');
    Route::post('/admin/events/assign', [AdminOperatorAssignmentController::class, 'store'])
        ->middleware('role:admin')
        ->name('admin.events.assign');
    Route::get('/admin/live-monitoring', [AdminLiveMonitoringController::class, 'index'])
        ->middleware('role:admin')
        ->name('admin.live-monitoring.index');
    Route::post('/admin/live-monitoring', [AdminLiveMonitoringController::class, 'store'])
        ->middleware('role:admin')
        ->name('admin.live-monitoring.store');
    Route::patch('/admin/events/{event}/stream', [AdminEventController::class, 'updateStream'])
        ->middleware('role:admin')
        ->name('admin.events.stream.update');
    Route::patch('/admin/events/{event}/streamcut', [AdminEventController::class, 'updateStreamcut'])
        ->middleware('role:admin')
        ->name('admin.events.streamcut.update');
    Route::patch('/admin/events/{event}/fine-cut', [AdminEventController::class, 'updateFineCut'])
        ->middleware('role:admin')
        ->name('admin.events.fine-cut.update');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
});

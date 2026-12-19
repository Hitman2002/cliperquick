<?php

use App\ClipStatus;
use App\Models\Clip;
use App\Services\MimirApprovalLogger;
use App\Services\MimirProcessedSender;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('streamcut:start-due')->everyMinute()->withoutOverlapping(10);
Schedule::command('streamcut:auto-release-ports')->everyMinute()->withoutOverlapping(10);

Artisan::command('mimir:send-clip {clip} {--dry-run}', function (MimirProcessedSender $sender, MimirApprovalLogger $logger) {
    $clip = Clip::query()->with('event')->findOrFail((int) $this->argument('clip'));
    if ($clip->status !== ClipStatus::Approved || ! $clip->video_path) {
        throw new RuntimeException('Mimiru se može poslati samo odobren i sačuvan klip.');
    }

    if ($this->option('dry-run')) {
        $mimirId = $logger->recordingIdFor($clip);
        if ($mimirId === null) {
            throw new RuntimeException('Mimir ID za klip nije pronađen.');
        }
        $this->line(json_encode([
            'url' => config('services.mimir.processed_url'),
            'verify_ssl' => (bool) config('services.mimir.verify_ssl', true),
            'payload' => $logger->payload($clip, $mimirId),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return;
    }

    $response = $sender->send($clip);
    $this->info("Klip {$clip->id} poslat Mimiru. HTTP {$response->status()}.");
})->purpose('Pošalji odobren klip na Mimir processed endpoint');

<?php

namespace App\Jobs;

use App\Models\MimirStream;
use App\Services\MimirProcessedSender;
use App\Services\MimirTestMode;
use App\Services\MimirTestVideo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendMimirTestHighlights implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $recordingId)
    {
        $this->onConnection('database')->onQueue('mimir-test')->afterCommit();
    }

    public function handle(MimirTestMode $mode, MimirTestVideo $video, MimirProcessedSender $sender): void
    {
        if (! $mode->enabled()) {
            MimirStream::query()->whereKey($this->recordingId)->where('test_status', 'queued')->update(['test_status' => 'cancelled']);

            return;
        }

        if (! MimirStream::query()->whereKey($this->recordingId)->where('test_status', 'queued')->update(['test_status' => 'processing'])) {
            return;
        }

        $recording = MimirStream::query()->findOrFail($this->recordingId);
        try {
            $duration = $video->durationMilliseconds($recording->test_source_url);
            $highlights = $video->highlights($recording->mimir_id, $duration);
            $recording->forceFill(['test_duration_ms' => $duration, 'test_highlights' => $highlights])->save();

            foreach ($highlights as $index => $highlight) {
                if (! $mode->enabled()) {
                    $recording->forceFill(['test_status' => 'cancelled'])->save();

                    return;
                }

                try {
                    $response = $sender->sendPayload($highlight['payload'], timeout: 8);
                    $highlights[$index]['sent'] = true;
                    Log::channel('send_mimir')->info('mimir.test_sent', [
                        'payload' => $highlight['payload'], 'http_status' => $response->status(),
                    ]);
                } catch (Throwable $exception) {
                    $highlights[$index]['error'] = $exception instanceof RequestException
                        ? 'API je vratio HTTP '.$exception->response->status().'.'
                        : 'Slanje nije potvrđeno; nema automatskog ponavljanja.';
                    Log::channel('send_mimir')->warning('mimir.test_failed', [
                        'payload' => $highlight['payload'], 'reason' => $highlights[$index]['error'],
                    ]);
                }

                $recording->forceFill(['test_highlights' => $highlights])->save();
            }

            $hasErrors = count(array_filter($highlights, fn (array $highlight): bool => ! $highlight['sent'])) > 0;
            $recording->forceFill([
                'test_status' => $hasErrors ? 'failed' : 'completed',
                'test_error' => $hasErrors ? 'Nisu potvrđena sva slanja. Pogledajte rezultate ispod.' : null,
            ])->save();
        } catch (Throwable $exception) {
            $recording->forceFill([
                'test_status' => 'failed',
                'test_error' => $exception instanceof RuntimeException
                    ? $exception->getMessage() : 'Merenje videa je prekinuto. Proverite dostupnost MP4 izvora.',
            ])->save();
            Log::channel('send_mimir')->warning('mimir.test_probe_failed', ['id' => $recording->mimir_id]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        MimirStream::query()->whereKey($this->recordingId)->whereIn('test_status', ['queued', 'processing'])->update([
            'test_status' => 'failed',
            'test_error' => 'Test obrada je prekinuta; slanja se ne ponavljaju automatski.',
        ]);
    }
}

<?php

namespace App\Services;

use App\Jobs\SendMimirTestHighlights;
use App\Models\MimirStream;
use Illuminate\Support\Facades\DB;

class MimirTestMode
{
    public function enabled(): bool
    {
        return (bool) DB::table('mimir_test_settings')->where('id', 1)->value('enabled');
    }

    public function setEnabled(bool $enabled): void
    {
        DB::table('mimir_test_settings')->where('id', 1)->update(['enabled' => $enabled]);
    }

    public function enqueue(MimirStream $recording, ?string $url): void
    {
        if ($url === null || ! str_ends_with(strtolower((string) parse_url($url, PHP_URL_PATH)), '.mp4') || ! $this->enabled()) {
            return;
        }

        DB::transaction(function () use ($recording, $url): void {
            $claimed = MimirStream::query()->whereKey($recording->id)->whereNull('test_status')->update([
                'test_status' => 'queued',
                'test_source_url' => $url,
            ]);

            if ($claimed) {
                SendMimirTestHighlights::dispatch($recording->id);
            }
        });
    }
}

<?php

namespace App\Services\MediaEngine;

use Closure;
use Illuminate\Support\Facades\DB;

final class MockMediaEngineStateStore
{
    public function execute(Closure $action): mixed
    {
        if (config('media_engine.driver') !== 'mock' || ! in_array(app()->environment(), ['local', 'testing'], true)) {
            throw new \LogicException('Media Engine integration is disabled.');
        }

        return DB::transaction(function () use ($action): mixed {
            DB::table('media_engine_mock_states')->insertOrIgnore([
                'id' => 1,
                'payload' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $row = DB::table('media_engine_mock_states')->where('id', 1)->lockForUpdate()->first();
            $client = new MockMediaEngineClient;
            if ($row->payload !== null) {
                $client->restoreState(json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR));
            }

            $result = $action($client);
            DB::table('media_engine_mock_states')->where('id', 1)->update([
                'payload' => json_encode($client->exportState(), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

            return $result;
        }, 3);
    }

    public function reset(): void
    {
        if (config('media_engine.driver') !== 'mock' || ! in_array(app()->environment(), ['local', 'testing'], true)) {
            throw new \LogicException('Media Engine integration is disabled.');
        }

        DB::transaction(function (): void {
            DB::table('media_engine_mock_states')->where('id', 1)->delete();
        });
    }
}

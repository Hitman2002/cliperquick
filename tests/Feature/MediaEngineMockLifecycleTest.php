<?php

namespace Tests\Feature;

use App\Services\MediaEngine\MediaEngineClientInterface;
use App\Services\MediaEngine\PersistentMockMediaEngineClient;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MediaEngineMockLifecycleTest extends TestCase
{
    public function test_operation_and_idempotency_survive_a_new_application_lifecycle(): void
    {
        $databasePath = tempnam(sys_get_temp_dir(), 'cq012-mock-');
        if ($databasePath === false) {
            $this->fail('Could not create isolated SQLite database.');
        }

        try {
            config()->set('database.connections.sqlite.database', $databasePath);
            config()->set('media_engine.driver', 'mock');
            DB::purge('sqlite');
            Artisan::call('migrate:fresh', ['--database' => 'sqlite', '--force' => true, '--no-interaction' => true]);
            $first = app(MediaEngineClientInterface::class);
            $operation = $first->startChannel('channel-a', 'cross-request-start', '1');

            DB::purge('sqlite');
            $this->refreshApplication();
            config()->set('database.connections.sqlite.database', $databasePath);
            config()->set('media_engine.driver', 'mock');
            DB::purge('sqlite');
            $second = app(MediaEngineClientInterface::class);

            $this->assertNotSame($first, $second);
            $this->assertSame($operation->id, $second->startChannel('channel-a', 'cross-request-start', '1')->id);
            $this->assertSame('accepted', $second->operation($operation->id)->state);
            $second->completeOperation($operation->id);
            $this->assertSame('running', $second->channel('channel-a')['state']);
            $this->assertCount(10, app(PersistentMockMediaEngineClient::class)->monitoringChannels());
        } finally {
            DB::purge('sqlite');
            unlink($databasePath);
        }
    }
}

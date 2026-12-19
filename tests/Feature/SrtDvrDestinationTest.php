<?php

namespace Tests\Feature;

use App\Models\Stream;
use App\Models\User;
use App\Services\SrtDvrManager;
use App\Services\SrtDvrStorageBox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class SrtDvrDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_local_archive_can_be_switched_to_storage_box_without_losing_its_session(): void
    {
        $operator = User::factory()->create();
        Stream::query()->create([
            'user_id' => $operator->id,
            'name' => 'Rennes - Dinamo Zg',
            'protocol' => 'srt',
            'url' => 'srt://127.0.0.1:8890?streamid=read:m-aux-tou',
        ]);
        $session = (string) Str::uuid();
        $portDirectory = storage_path('app/private/srt-archives/10020');
        $directory = $portDirectory.'/'.$session;
        File::ensureDirectoryExists($directory);
        File::put($portDirectory.'/active.json', json_encode(['id' => $session], JSON_THROW_ON_ERROR));
        File::put($directory.'/metadata.json', json_encode([
            'id' => $session,
            'port' => 10020,
            'destination' => 'local',
            'title' => 'Rennes - Dinamo Zg',
            'started_at' => '2026-12-10T18:45:00Z',
            'stopped_at' => null,
        ], JSON_THROW_ON_ERROR));
        $this->mock(SrtDvrStorageBox::class, function (MockInterface $mock) use ($session): void {
            $mock->shouldReceive('prepare')->once()->with(10020, $session);
        });
        $dvr = new class(app(SrtDvrStorageBox::class)) extends SrtDvrManager
        {
            public array $actions = [];

            protected function control(int $port, string $action): void
            {
                $this->actions[] = [$port, $action];
            }
        };

        try {
            $dvr->start(10020, 'storage_box');

            $metadata = json_decode(File::get($directory.'/metadata.json'), true);
            $this->assertSame('storage_box', $metadata['destination']);
            $this->assertSame($session, json_decode(File::get($portDirectory.'/active.json'), true)['id']);
            $this->assertSame([[10020, 'start-sync'], [10020, 'start']], $dvr->actions);
        } finally {
            File::delete($portDirectory.'/active.json');
            File::deleteDirectory($directory);
        }
    }
}

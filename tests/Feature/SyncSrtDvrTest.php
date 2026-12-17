<?php

namespace Tests\Feature;

use App\Services\SrtDvrStorageBox;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class SyncSrtDvrTest extends TestCase
{
    public function test_stopped_storage_box_archive_is_uploaded_and_marked_complete(): void
    {
        $session = (string) Str::uuid();
        $directory = storage_path('app/private/srt-archives/10020/'.$session);
        File::ensureDirectoryExists($directory);
        File::put($directory.'/metadata.json', json_encode([
            'id' => $session,
            'port' => 10020,
            'destination' => 'storage_box',
            'stopped_at' => '2026-12-10T21:00:00Z',
        ], JSON_THROW_ON_ERROR));
        $this->mock(SrtDvrStorageBox::class, function (MockInterface $mock) use ($session, $directory): void {
            $mock->shouldReceive('sync')->once()->with(10020, $session, $directory);
        });

        try {
            $this->artisan('streamcut:sync-dvr', ['port' => 10020])->assertExitCode(0);

            $status = json_decode(File::get($directory.'/sync-status.json'), true);
            $this->assertSame('complete', $status['state']);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_unknown_port_is_rejected_before_any_upload(): void
    {
        $this->artisan('streamcut:sync-dvr', ['port' => 10025])->assertExitCode(1);
    }
}

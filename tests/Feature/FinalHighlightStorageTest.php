<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Exceptions\FinalHighlightStorageException;
use App\Jobs\ArchiveManualClip;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\FinalHighlightStorage;
use App\Services\FinishClipReplacement;
use App\Services\MimirApprovalLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FinalHighlightStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_mounted_video_range_is_read_without_starting_ssh(): void
    {
        Storage::fake('local');
        $path = 'final_highlights/events/event-1/clip-1/final-0123456789abcdef.mp4';
        Storage::disk('local')->put('mounted-box/'.$path, '0123456789');
        config()->set('services.final_highlights.mount_path', Storage::disk('local')->path('mounted-box'));
        $storage = new class extends FinalHighlightStorage
        {
            protected function streamProcess(string $path, int $blockSize, int $skip, int $blocks): Process
            {
                throw new \LogicException('Mounted video should not start SSH.');
            }
        };

        $originalOutputLevel = ob_get_level();
        try {
            ob_start();
            $storage->stream($path, 2, 4);
            $content = ob_get_clean();

            $this->assertSame(10, $storage->size($path));
            $this->assertSame('234', $content);
        } finally {
            while (ob_get_level() > $originalOutputLevel) {
                ob_end_clean();
            }
        }
    }

    public function test_short_remote_video_range_is_streamed_when_ssh_exits_immediately(): void
    {
        $storage = new class extends FinalHighlightStorage
        {
            protected function streamProcess(string $path, int $blockSize, int $skip, int $blocks): Process
            {
                return new Process([PHP_BINARY, '-r', "echo '0123456789';"]);
            }
        };

        $originalOutputLevel = ob_get_level();
        try {
            ob_start();
            $storage->stream('final_highlights/events/event-1/clip-1/final-0123456789abcdef.mp4', 2, 4);
            $content = ob_get_clean();

            $this->assertSame('234', $content);
        } finally {
            while (ob_get_level() > $originalOutputLevel) {
                ob_end_clean();
            }
        }
    }

    public function test_operator_can_request_a_byte_range_from_a_remote_final_video(): void
    {
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create(['status' => ClipStatus::Approved]);
        $clip->update(['video_path' => "final_highlights/events/event-{$event->id}/clip-{$clip->id}/final-0123456789abcdef.mp4"]);
        $this->mock(FinalHighlightStorage::class, function ($mock): void {
            $mock->shouldReceive('isRemotePath')->once()->andReturn(true);
            $mock->shouldReceive('size')->once()->andReturn(10);
            $mock->shouldReceive('stream')->once()->withArgs(function ($path, $start, $end): bool {
                $this->assertSame(2, $start);
                $this->assertSame(4, $end);
                echo '234';

                return true;
            });
        });

        $this->get(route('operator.clips.video', $clip))->assertRedirect('/login');
        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignedEvents()->attach($event);
        $response = $this->actingAs($operator)
            ->withHeader('Range', 'bytes=2-4')->get(route('operator.clips.video', $clip));

        $response->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-4/10');
        $this->assertSame('234', $response->streamedContent());
    }

    public function test_failed_remote_upload_remains_processing_until_retries_are_exhausted(): void
    {
        $event = Event::factory()->create(['first_half_mp4_url' => 'https://video.example.test/first.mp4']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Processing,
            'source_video_url' => $event->first_half_mp4_url,
            'cut_in_seconds' => 10,
            'cut_out_seconds' => 20,
        ]);
        $localPath = "approved-clips/{$event->id}/123e4567-e89b-12d3-a456-426614174000.mp4";
        $this->mock(ClipArchiveService::class, function ($mock) use ($localPath): void {
            $mock->shouldReceive('archiveRemoteMp4')->once()->andReturn($localPath);
            $mock->shouldReceive('deleteArchivedMedia')->once()->with($localPath);
        });
        $this->mock(FinalHighlightStorage::class, function ($mock): void {
            $mock->shouldReceive('publish')->once()->andThrow(new FinalHighlightStorageException('Storage Box nije dostupan.'));
        });

        $job = new ArchiveManualClip($clip->id);
        try {
            $job->handle(app(ClipArchiveService::class), app(MimirApprovalLogger::class), app(FinalHighlightStorage::class), app(FinishClipReplacement::class));
            $this->fail('The upload should be retried.');
        } catch (FinalHighlightStorageException $exception) {
            $this->assertSame(ClipStatus::Processing, $clip->fresh()->status);
            $job->failed($exception);
        }

        $this->assertSame(ClipStatus::Failed, $clip->fresh()->status);
        $this->assertNull($clip->fresh()->video_path);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\ScoreboardClockOcr;
use App\Sport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

class ScoreboardSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_synchronizes_the_scoreboard_from_a_live_frame(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/live.m3u8']);
        $operator->assignedEvents()->attach($event);
        $this->mock(ScoreboardClockOcr::class, function (MockInterface $mock): void {
            $mock->shouldReceive('read')->once()->withArgs(fn ($path, $sport) => is_file($path) && $sport === Sport::Football)
                ->andReturn(3624);
        });

        $this->actingAs($operator)->withHeaders(['Accept' => 'application/json'])
            ->post(route('operator.events.scoreboard-sync', $event), [
                'frame_utc' => '2026-11-30T21:05:00.000Z',
                'frame_top' => $this->frame(),
            ])->assertOk()->assertJsonPath('clock', '60:24')->assertJsonPath('seconds', 3624);

        $this->assertSame(3624, $event->fresh()->scoreboard_sync_seconds);
        $this->assertSame('2026-11-30T21:05:00+00:00', $event->fresh()->scoreboard_sync_frame_utc->toIso8601String());
    }

    public function test_unreadable_clock_does_not_replace_the_last_synchronization(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/live.m3u8',
            'scoreboard_sync_frame_utc' => '2026-11-30T20:00:00Z',
            'scoreboard_sync_seconds' => 1200,
        ]);
        $operator->assignedEvents()->attach($event);
        $this->mock(ScoreboardClockOcr::class, fn (MockInterface $mock) => $mock->shouldReceive('read')->once()->andReturn(null));

        $this->actingAs($operator)->withHeaders(['Accept' => 'application/json'])
            ->post(route('operator.events.scoreboard-sync', $event), [
                'frame_utc' => '2026-11-30T21:05:00.000Z',
                'frame_top' => $this->frame(),
            ])->assertUnprocessable()->assertJsonValidationErrors(['frame_top']);

        $this->assertSame(1200, $event->fresh()->scoreboard_sync_seconds);
    }

    public function test_basketball_checks_both_scoreboard_positions(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'sport' => Sport::Basketball,
            'stream_url' => 'https://video.example.test/live.m3u8',
        ]);
        $operator->assignedEvents()->attach($event);
        $this->mock(ScoreboardClockOcr::class, fn (MockInterface $mock) => $mock->shouldReceive('read')
            ->twice()->andReturn(null, 506));

        $this->actingAs($operator)->withHeaders(['Accept' => 'application/json'])
            ->post(route('operator.events.scoreboard-sync', $event), [
                'frame_utc' => '2026-11-30T21:05:00.000Z',
                'frame_top' => $this->frame(),
                'frame_bottom' => $this->frame(),
            ])->assertOk()->assertJsonPath('clock', '8:26');

        $this->assertSame(506, $event->fresh()->scoreboard_sync_seconds);
    }

    public function test_non_operator_cannot_synchronize_a_scoreboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/live.m3u8']);

        $this->actingAs($admin)->withHeaders(['Accept' => 'application/json'])
            ->post(route('operator.events.scoreboard-sync', $event), [
                'frame_utc' => '2026-11-30T21:05:00.000Z',
                'frame_top' => $this->frame(),
            ])->assertForbidden();
    }

    public function test_event_page_restores_the_saved_scoreboard_anchor(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/live.m3u8',
            'scoreboard_sync_frame_utc' => '2026-11-30T21:05:00Z',
            'scoreboard_sync_seconds' => 3624,
        ]);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('sin.time')
            ->assertSee('data-scoreboard-sync-seconds="3624"', false);
    }

    private function frame(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('clock.jpg', file_get_contents(base_path('tests/scoreboard-test.jpg')));
    }
}

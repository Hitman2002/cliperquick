<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Sport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OperatorEventRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_a_saved_recording(): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        Storage::disk('local')->put($event->recordingPath(), 'private recording');

        $this->get(route('operator.events.recording', $event))->assertRedirect(route('login'));
    }

    public function test_admin_cannot_open_an_operator_recording(): void
    {
        $event = Event::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('operator.events.recording', $event))->assertForbidden();
    }

    public function test_missing_recording_returns_404(): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get(route('operator.events.recording', $event))->assertNotFound();
    }

    public function test_an_event_without_a_recording_cannot_serve_another_events_file(): void
    {
        Storage::fake('local');
        $recorded = Event::factory()->create();
        $unrecorded = Event::factory()->create();
        Storage::disk('local')->put($recorded->recordingPath(), 'another event recording');
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get(route('operator.events.recording', $unrecorded))->assertNotFound();
    }

    #[TestWith(['bytes=4-11', 'bytes 4-11/36'])]
    #[TestWith(['bytes=-8', 'bytes 28-35/36'])]
    public function test_operator_can_seek_through_a_saved_recording(string $range, string $contentRange): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignedEvents()->attach($event);
        Storage::disk('local')->put($event->recordingPath(), '0123456789abcdefghijklmnopqrstuvwxyz');

        $response = $this->actingAs($operator)->withHeaders(['Range' => $range])
            ->get(route('operator.events.recording', $event));

        $response->assertStatus(206)->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Range', $contentRange)
            ->assertHeader('Content-Length', '8');
        $this->assertSame(Storage::disk('local')->path($event->recordingPath()), $response->baseResponse->getFile()->getPathname());
    }

    public function test_range_outside_the_saved_recording_returns_416(): void
    {
        Storage::fake('local');
        $event = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignedEvents()->attach($event);
        Storage::disk('local')->put($event->recordingPath(), 'recording');

        $this->actingAs($operator)->withHeaders(['Range' => 'bytes=1000-2000'])
            ->get(route('operator.events.recording', $event))->assertStatus(416);
    }

    public function test_event_opens_the_saved_recording_and_keeps_the_live_source_available(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['sport' => Sport::Basketball, 'stream_url' => 'https://video.example.test/live.m3u8']);
        $operator->assignedEvents()->attach($event);
        $recordingUrl = route('operator.events.recording', $event);
        $event->update(['first_half_mp4_url' => $recordingUrl]);

        $this->actingAs($operator)->get(route('operator.events.show', $event))->assertOk()
            ->assertSee('src="'.$recordingUrl.'"', false)
            ->assertSee('data-source-kind="mp4"', false)
            ->assertSee('Sačuvani snimak')->assertSee('Uživo')
            ->assertSee('data-url="'.$event->stream_url.'"', false);
    }
}

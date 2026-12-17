<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\MediaEngineAssignment;
use App\Models\MediaEngineRecordingSession;
use App\Services\MediaEngine\ChannelReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaEngineReservationTest extends TestCase
{
    use RefreshDatabase;

    public function test_channel_cannot_be_reserved_for_two_concurrent_events(): void
    {
        $first = Event::factory()->create();
        $second = Event::factory()->create();
        $reservations = new ChannelReservationService;
        $reservations->reserve($first->id, 'channel-a');

        $this->expectException(QueryException::class);
        $reservations->reserve($second->id, 'channel-a');
    }

    public function test_event_cannot_hold_two_active_channels(): void
    {
        $event = Event::factory()->create();
        $reservations = new ChannelReservationService;
        $reservations->reserve($event->id, 'channel-a');

        $this->expectException(QueryException::class);
        $reservations->reserve($event->id, 'channel-b');
    }

    public function test_released_channel_can_be_reused_without_losing_old_session(): void
    {
        $first = Event::factory()->create();
        $second = Event::factory()->create();
        $reservations = new ChannelReservationService;
        $assignment = $reservations->reserve($first->id, 'channel-a');
        $session = $reservations->attachRecording($assignment, 'session-old', 'operation-start-old');
        $reservations->release($assignment);
        $nextAssignment = $reservations->reserve($second->id, 'channel-a');

        $this->assertNotSame($assignment->id, $nextAssignment->id);
        $this->assertSame('session-old', $session->fresh()->external_session_id);
        $this->assertSame($assignment->id, $session->fresh()->media_engine_assignment_id);
        $this->assertSame(2, MediaEngineAssignment::count());
    }

    public function test_development_factories_preserve_channel_and_session_identity(): void
    {
        $assignment = MediaEngineAssignment::factory()->create();
        $session = MediaEngineRecordingSession::factory()->for($assignment, 'assignment')->create();

        $this->assertSame($assignment->event_id, $assignment->fresh()->active_event_id);
        $this->assertSame($assignment->id, $session->assignment->id);
        $this->assertNotSame($assignment->channel_id, $session->external_session_id);
    }
}

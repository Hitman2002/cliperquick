<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorEventAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_access_two_assigned_events_but_no_other_event(): void
    {
        Http::fake();

        $firstEvent = Event::factory()->create();
        $secondEvent = Event::factory()->create();
        $otherEvent = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator', 'allowed_event_id' => $firstEvent->id]);
        $operator->assignedEvents()->attach($secondEvent);
        $secondClip = Clip::factory()->for($secondEvent)->create(['status' => ClipStatus::Pending]);
        $otherClip = Clip::factory()->for($otherEvent)->create(['status' => ClipStatus::Pending]);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->pluck('id')->sort()->values()->all() === [$firstEvent->id, $secondEvent->id]);
        $this->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->pluck('id')->all() === [$secondClip->id]);
        $this->get(route('operator.events.show', $firstEvent))->assertOk();
        $this->get(route('operator.events.show', $secondEvent))->assertOk();
        $this->get(route('operator.events.show', $otherEvent))->assertNotFound();
        $this->get(route('operator.events.edit', $firstEvent))->assertOk();
        $this->get(route('operator.events.edit', $otherEvent))->assertNotFound();
        $this->get(route('operator.clips.show', $secondClip))
            ->assertRedirect(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $secondClip->id]));
        $this->get(route('operator.clips.show', $otherClip))->assertNotFound();
        $this->post(route('operator.events.store'))->assertNotFound();
    }

    public function test_restricted_operator_only_sees_assigned_event_and_its_clips_in_workspaces(): void
    {
        Http::fake();

        $assignedEvent = Event::factory()->create(['home_team' => 'Paris Saint Germain', 'away_team' => 'Barcelona']);
        $otherEvent = Event::factory()->create(['home_team' => 'Old Home', 'away_team' => 'Old Away']);
        $operator = User::factory()->create(['role' => 'operator', 'allowed_event_id' => $assignedEvent->id]);
        $assignedPendingClip = Clip::factory()->for($assignedEvent)->create(['status' => ClipStatus::Pending]);
        $otherPendingClip = Clip::factory()->for($otherEvent)->create(['status' => ClipStatus::Pending]);
        Clip::factory()->for($assignedEvent)->create(['status' => ClipStatus::Approved]);
        Clip::factory()->for($otherEvent)->create(['status' => ClipStatus::Approved]);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->pluck('id')->all() === [$assignedEvent->id])
            ->assertDontSee('Old Home')
            ->assertDontSee('Kreiraj event');

        $this->get(route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $otherPendingClip->id]))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->pluck('id')->all() === [$assignedPendingClip->id])
            ->assertViewHas('requestedClip', null);

        $this->get(route('operator.workspace', ['section' => 'storage-box']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->pluck('id')->all() === [$assignedEvent->id]);
    }

    public function test_restricted_operator_cannot_open_another_event_or_clip_directly(): void
    {
        Http::fake();

        $assignedEvent = Event::factory()->create();
        $otherEvent = Event::factory()->create();
        $otherClip = Clip::factory()->for($otherEvent)->create(['status' => ClipStatus::Pending]);
        $operator = User::factory()->create(['role' => 'operator', 'allowed_event_id' => $assignedEvent->id]);

        $this->actingAs($operator)->get(route('operator.events.show', $assignedEvent))->assertOk();
        $this->get(route('operator.events.show', $otherEvent))->assertNotFound();
        $this->get(route('operator.events.recording', $otherEvent))->assertNotFound();
        $this->get(route('operator.storage.show', $otherEvent))->assertNotFound();
        $this->get(route('operator.clips.show', $otherClip))->assertNotFound();
        $this->get(route('operator.clips.video', $otherClip))->assertNotFound();
        $this->get(route('operator.events.clips.status', [$otherEvent, $otherClip]))->assertNotFound();
        $this->patch(route('operator.clips.decline', $otherClip))->assertNotFound();
    }

    public function test_restricted_operator_cannot_create_another_event_or_change_global_settings(): void
    {
        $assignedEvent = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator', 'allowed_event_id' => $assignedEvent->id]);

        $this->actingAs($operator)->post(route('operator.events.store'))->assertNotFound();
        $this->get(route('operator.workspace', ['section' => 'settings']))->assertNotFound();
        $this->patch(route('operator.settings.mimir-test-mode.update'))->assertNotFound();
        $this->assertDatabaseCount('events', 1);
    }

    public function test_operator_without_assignment_cannot_see_events(): void
    {
        Http::fake();

        $firstEvent = Event::factory()->create();
        $secondEvent = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->isEmpty());
        $this->get(route('operator.events.show', $firstEvent))->assertNotFound();
        $this->get(route('operator.events.show', $secondEvent))->assertNotFound();
    }

    public function test_live_monitor_assignment_does_not_grant_event_editor_or_clip_permissions(): void
    {
        Http::fake();

        $monitoredEvent = Event::factory()->create(['stream_url' => 'https://example.test/assigned.m3u8']);
        $otherEvent = Event::factory()->create(['stream_url' => 'https://example.test/other.m3u8']);
        $monitoredClip = Clip::factory()->for($monitoredEvent)->create(['status' => ClipStatus::Pending]);
        $otherClip = Clip::factory()->for($otherEvent)->create(['status' => ClipStatus::Pending]);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach($monitoredEvent, ['slot' => 1]);

        $this->actingAs($manager)->get(route('operator.workspace', ['section' => 'live-monitoring']))
            ->assertOk()
            ->assertSee('assigned.m3u8')
            ->assertDontSee('other.m3u8');
        $this->get(route('operator.live-monitoring.clips'))
            ->assertOk()
            ->assertJsonCount(1, 'clips')
            ->assertJsonPath('clips.0.eventId', $monitoredEvent->id);
        $this->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->isEmpty());
        $this->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->isEmpty());

        foreach ([$monitoredEvent, $otherEvent] as $event) {
            $this->get(route('operator.events.show', $event))->assertNotFound();
            $this->get(route('operator.events.edit', $event))->assertNotFound();
            $this->get(route('operator.events.recording', $event))->assertNotFound();
            $this->get(route('operator.storage.show', $event))->assertNotFound();
            $this->patch(route('operator.events.update', $event), [])->assertNotFound();
            $this->post(route('operator.events.clips.store', $event), [])->assertNotFound();
        }

        foreach ([$monitoredClip, $otherClip] as $clip) {
            $this->get(route('operator.clips.show', $clip))->assertNotFound();
            $this->get(route('operator.clips.video', $clip))->assertNotFound();
            $this->get(route('operator.clips.poster', $clip))->assertNotFound();
            $this->patch(route('operator.clips.update', $clip), [])->assertNotFound();
            $this->patch(route('operator.clips.approve', $clip))->assertNotFound();
            $this->patch(route('operator.clips.decline', $clip))->assertNotFound();
            $this->delete(route('operator.clips.destroy', $clip))->assertNotFound();
        }

        $this->post(route('operator.events.store'), [])->assertNotFound();
        $this->get(route('operator.workspace', ['section' => 'settings']))->assertNotFound();
        $this->assertDatabaseCount('events', 2);
        $this->assertDatabaseCount('clips', 2);
    }

    public function test_company_membership_does_not_transfer_event_access_to_live_manager(): void
    {
        $event = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator', 'allowed_event_id' => $event->id]);
        $manager = User::factory()->create(['role' => 'live_manager', 'company_id' => $operator->company_id]);

        $this->actingAs($manager)->get(route('operator.events.show', $event))->assertNotFound();
    }

    public function test_expired_live_manager_cannot_read_monitoring_data(): void
    {
        $event = Event::factory()->create();
        $manager = User::factory()->create(['role' => 'live_manager', 'permission_ends_at' => now()->subDay()]);
        $manager->liveMonitoringEvents()->attach($event, ['slot' => 1]);

        $this->actingAs($manager)->get(route('operator.workspace', ['section' => 'live-monitoring']))
            ->assertRedirect(route('login'));
        $this->actingAs($manager)->get(route('operator.live-monitoring.clips'))
            ->assertRedirect(route('login'));
    }
}

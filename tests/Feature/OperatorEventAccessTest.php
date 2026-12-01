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

    public function test_unrestricted_operator_can_still_see_all_events(): void
    {
        Http::fake();

        $firstEvent = Event::factory()->create();
        $secondEvent = Event::factory()->create();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->pluck('id')->sort()->values()->all() === [$firstEvent->id, $secondEvent->id]);
        $this->get(route('operator.events.show', $firstEvent))->assertOk();
        $this->get(route('operator.events.show', $secondEvent))->assertOk();
    }
}

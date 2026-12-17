<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminOperatorAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_manual_import_and_all_events_on_the_creation_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['home_team' => 'Srbija', 'away_team' => 'Španija']);

        $this->actingAs($admin)->get(route('admin.events.create'))
            ->assertOk()
            ->assertSee('Ručno kreiranje')
            ->assertSee('Uvoz iz Sportradara')
            ->assertSee('id="admin-create-event-modal"', false)
            ->assertSee('id="admin-import-event-modal"', false)
            ->assertSee('data-event-form', false)
            ->assertSee('Srbija - Španija')
            ->assertSee($operator->name)
            ->assertSee('data-event-id="'.$event->id.'"', false);

        $this->get(route('admin.events.create', ['mode' => 'import']))
            ->assertOk()
            ->assertSee('Povezivanje ćemo završiti kada bude dostupan endpoint')
            ->assertDontSee('data-auto-open', false);
    }

    public function test_admin_assignment_moves_events_to_one_operator_and_limits_cliper_combo(): void
    {
        Http::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $firstOperator = User::factory()->create(['role' => 'operator']);
        $secondOperator = User::factory()->create(['role' => 'operator']);
        $firstEvent = Event::factory()->create();
        $secondEvent = Event::factory()->create();
        $otherEvent = Event::factory()->create();
        $firstClip = Clip::factory()->for($firstEvent)->create(['status' => ClipStatus::Pending]);
        $secondClip = Clip::factory()->for($secondEvent)->create(['status' => ClipStatus::Pending]);
        Clip::factory()->for($otherEvent)->create(['status' => ClipStatus::Pending]);
        $firstOperator->assignedEvents()->attach($firstEvent);

        $this->actingAs($admin)->post(route('admin.events.assign'), [
            'operator_id' => $secondOperator->id,
            'event_ids' => [$firstEvent->id, $secondEvent->id],
        ])->assertRedirect();

        $this->assertDatabaseMissing('event_user', ['user_id' => $firstOperator->id, 'event_id' => $firstEvent->id]);
        $this->assertDatabaseHas('event_user', ['user_id' => $secondOperator->id, 'event_id' => $firstEvent->id]);
        $this->assertDatabaseHas('event_user', ['user_id' => $secondOperator->id, 'event_id' => $secondEvent->id]);

        $this->actingAs($secondOperator)->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->pluck('id')->sort()->values()->all() === [$firstClip->id, $secondClip->id]);
        $this->get(route('operator.events.show', $otherEvent))->assertNotFound();
        $this->actingAs($firstOperator)->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->isEmpty());
    }

    public function test_unassigned_operator_sees_no_events_or_clips(): void
    {
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create(['status' => ClipStatus::Pending]);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'events']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->isEmpty());
        $this->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->isEmpty());
        $this->get(route('operator.events.show', $event))->assertNotFound();
        $this->get(route('operator.clips.video', $clip))->assertNotFound();
        $this->post(route('operator.events.store'))->assertNotFound();
    }

    public function test_assignment_rejects_non_operator_and_non_admin_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $liveManager = User::factory()->create(['role' => 'live_manager']);
        $event = Event::factory()->create();

        $this->actingAs($operator)->post(route('admin.events.assign'), [
            'operator_id' => $operator->id,
            'event_ids' => [$event->id],
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.events.assign'), [
            'operator_id' => $liveManager->id,
            'event_ids' => [$event->id],
        ])->assertSessionHasErrors('operator_id');
        $this->assertDatabaseCount('event_user', 0);
    }
}

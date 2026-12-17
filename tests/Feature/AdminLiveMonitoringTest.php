<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLiveMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_assign_four_ordered_events_and_replace_a_managers_slots(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $events = Event::factory()->count(5)->create();
        $stream = Stream::query()->create([
            'user_id' => $admin->id,
            'name' => 'Event video',
            'protocol' => 'hls',
            'url' => 'https://example.test/event.m3u8',
        ]);
        $events[0]->update([
            'stream_id' => $stream->id,
            'competition_logo_url' => '/live-monitoring-demo.svg',
            'home_club_logo_url' => 'https://example.test/home.png',
            'away_club_logo_url' => 'https://example.test/away.png',
        ]);

        $this->actingAs($admin)->get(route('admin.live-monitoring.index'))
            ->assertOk()
            ->assertSee($manager->email)
            ->assertSee($events[0]->home_team)
            ->assertSee('src="/live-monitoring-demo.svg"', false)
            ->assertSee('src="https://example.test/home.png"', false)
            ->assertSee('src="https://example.test/away.png"', false);

        $this->actingAs($admin)->post(route('admin.live-monitoring.store'), [
            'manager_id' => $manager->id,
            'event_ids' => $events->take(4)->pluck('id')->all(),
        ])->assertRedirect(route('admin.live-monitoring.index'));

        $this->assertSame($events->take(4)->pluck('id')->all(), $manager->liveMonitoringEvents()->pluck('events.id')->all());
        $this->actingAs($admin)->get(route('admin.live-monitoring.index'))
            ->assertOk()
            ->assertSee('data-assignment-filter="assigned"', false)
            ->assertSee('data-assignment-filter="unassigned"', false)
            ->assertSee('data-event-id="'.$events[0]->id.'" data-assigned-manager-id="'.$manager->id.'"', false)
            ->assertSee('data-event-id="'.$events[4]->id.'" data-assigned-manager-id=""', false)
            ->assertSee('data-manager-filter data-manager-id="'.$manager->id.'"', false);
        $this->actingAs($manager)->get(route('operator.workspace', ['section' => 'live-monitoring']))
            ->assertOk()
            ->assertSee('data-event-id="'.$events[0]->id.'"', false)
            ->assertSee('data-monitor-url="'.$stream->url.'"', false)
            ->assertDontSee('data-event-id="'.$events[4]->id.'"', false);

        $this->actingAs($admin)->post(route('admin.live-monitoring.store'), [
            'manager_id' => $manager->id,
            'event_ids' => [$events[4]->id, $events[3]->id, $events[2]->id, $events[1]->id],
        ])->assertRedirect(route('admin.live-monitoring.index'));

        $this->assertSame([$events[4]->id, $events[3]->id, $events[2]->id, $events[1]->id], $manager->liveMonitoringEvents()->pluck('events.id')->all());
    }

    public function test_only_admin_can_view_or_change_live_monitoring_assignments(): void
    {
        $manager = User::factory()->create(['role' => 'live_manager']);

        $this->get(route('admin.live-monitoring.index'))->assertRedirect(route('login'));
        $this->actingAs($manager)->get(route('admin.live-monitoring.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.live-monitoring.store'), [])->assertForbidden();
    }

    public function test_assignment_requires_four_distinct_events_and_a_live_manager(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $events = Event::factory()->count(4)->create();

        $this->actingAs($admin)->post(route('admin.live-monitoring.store'), [
            'manager_id' => $operator->id,
            'event_ids' => $events->pluck('id')->all(),
        ])->assertSessionHasErrors('manager_id');

        $this->actingAs($admin)->post(route('admin.live-monitoring.store'), [
            'manager_id' => $manager->id,
            'event_ids' => [$events[0]->id, $events[0]->id, $events[2]->id, $events[3]->id],
        ])->assertSessionHasErrors('event_ids.1');

        $this->assertSame([], $manager->liveMonitoringEvents()->pluck('events.id')->all());
    }

    public function test_assigning_a_stream_to_another_manager_moves_it_from_the_previous_manager(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $firstManager = User::factory()->create(['role' => 'live_manager']);
        $secondManager = User::factory()->create(['role' => 'live_manager']);
        $events = Event::factory()->count(5)->create();
        $events[4]->update(['stream_url' => 'https://example.test/shared.m3u8']);
        $alternateEvent = Event::factory()->create(['stream_url' => 'https://example.test/shared.m3u8']);
        $firstManager->liveMonitoringEvents()->attach($events->take(4)->mapWithKeys(
            fn (Event $event, int $index): array => [$event->id => ['slot' => $index + 1]]
        )->all());
        $secondManager->liveMonitoringEvents()->attach([$events[4]->id => ['slot' => 1]]);

        $this->actingAs($admin)->post(route('admin.live-monitoring.store'), [
            'manager_id' => $firstManager->id,
            'event_ids' => [$events[0]->id, $events[1]->id, $events[2]->id, $alternateEvent->id],
        ])->assertRedirect(route('admin.live-monitoring.index'));

        $this->assertSame([$events[0]->id, $events[1]->id, $events[2]->id, $alternateEvent->id], $firstManager->liveMonitoringEvents()->pluck('events.id')->all());
        $this->assertSame([], $secondManager->liveMonitoringEvents()->pluck('events.id')->all());
        $this->assertDatabaseMissing('live_monitor_assignments', ['event_id' => $events[4]->id]);
    }

    public function test_four_events_cannot_include_two_using_the_same_stream(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $events = Event::factory()->count(4)->create();
        $events[0]->update(['stream_url' => 'https://example.test/shared.m3u8']);
        $events[1]->update(['stream_url' => 'https://example.test/shared.m3u8']);

        $this->actingAs($admin)->post(route('admin.live-monitoring.store'), [
            'manager_id' => $manager->id,
            'event_ids' => $events->pluck('id')->all(),
        ])->assertSessionHasErrors('event_ids');

        $this->assertSame([], $manager->liveMonitoringEvents()->pluck('events.id')->all());
    }
}

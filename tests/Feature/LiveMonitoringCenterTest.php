<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\MediaEngine\ChannelReservationService;
use App\Services\MediaEngine\PersistentMockMediaEngineClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveMonitoringCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_sees_ten_synthetic_channels_with_separate_states(): void
    {
        config()->set('media_engine.driver', 'mock');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonPath('mode', 'mock')->assertJsonCount(10, 'channels')
            ->assertJsonPath('channels.0.channel_id', 'channel-a')
            ->assertJsonPath('channels.0.signal', 'online')
            ->assertJsonPath('channels.0.recording', 'inactive')
            ->assertJsonPath('channels.0.proxy_live', false)
            ->assertJsonPath('channels.0.proxy_dvr', false)
            ->assertJsonPath('channels.0.playback', 'not_configured')
            ->assertJsonPath('channels.0.synthetic', true);

        $this->actingAs($admin)->get(route('operator.live-monitoring-center'))
            ->assertOk()->assertSee('Sintetički mock podaci')->assertSee('Mock Channel 10');
    }

    public function test_live_manager_only_sees_an_explicitly_assigned_reserved_channel(): void
    {
        config()->set('media_engine.driver', 'mock');
        $events = Event::factory()->count(2)->create();
        $reservation = new ChannelReservationService;
        $reservation->reserve($events[0]->id, 'channel-a');
        $reservation->reserve($events[1]->id, 'channel-b');
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$events[0]->id => ['slot' => 1]]);
        $manager->assignedEvents()->attach($events[1]->id);

        $this->actingAs($manager)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonCount(1, 'channels')
            ->assertJsonPath('channels.0.channel_id', 'channel-a')
            ->assertJsonPath('channels.0.event.id', $events[0]->id);

        $manager->liveMonitoringEvents()->detach($events[0]->id);

        $this->actingAs($manager)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonCount(0, 'channels');
    }

    public function test_operator_sees_only_assigned_event_and_guest_cannot_open_read_routes(): void
    {
        config()->set('media_engine.driver', 'mock');
        $events = Event::factory()->count(2)->create();
        $reservations = new ChannelReservationService;
        $reservations->reserve($events[0]->id, 'channel-a');
        $reservations->reserve($events[1]->id, 'channel-b');
        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignedEvents()->attach($events[1]->id);

        foreach (['operator.live-monitoring-center', 'operator.live-monitoring-center.status'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }

        $this->actingAs($operator)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonCount(1, 'channels')
            ->assertJsonPath('channels.0.channel_id', 'channel-b')
            ->assertJsonPath('channels.0.event.id', $events[1]->id);
    }

    public function test_company_membership_and_expired_access_do_not_reveal_channels(): void
    {
        config()->set('media_engine.driver', 'mock');
        $event = Event::factory()->create();
        (new ChannelReservationService)->reserve($event->id, 'channel-a');
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$event->id => ['slot' => 1]]);
        $colleague = User::factory()->create(['role' => 'live_manager', 'company_id' => $manager->company_id]);

        $this->actingAs($colleague)->get(route('operator.live-monitoring-center'))
            ->assertOk()->assertSee('Nema dostupnih kanala')->assertDontSee($event->home_team);

        $manager->update(['permission_ends_at' => now()->subSecond()]);

        $this->actingAs($manager)->get(route('operator.live-monitoring-center.status'))
            ->assertRedirect(route('login'));
    }

    public function test_reassignment_hides_previous_recording_and_proxy(): void
    {
        config()->set('media_engine.driver', 'mock');
        $events = collect([
            Event::factory()->create(['home_team' => 'Previous CQ-004 Team']),
            Event::factory()->create(['home_team' => 'Current CQ-004 Team']),
        ]);
        $reservations = new ChannelReservationService;
        $first = $reservations->reserve($events[0]->id, 'channel-a');
        $client = app(PersistentMockMediaEngineClient::class);
        $start = $client->startChannel('channel-a', 'cq004-start', '1');
        $client->completeOperation($start->id);
        $recording = $client->startRecording('channel-a', (string) $events[0]->id, 'cq004-record');
        $client->completeOperation($recording->id);
        $client->setProxyAvailability('channel-a', true, true);
        $reservations->attachRecording($first, $recording->sessionId, $recording->id);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$events[0]->id => ['slot' => 1]]);

        $this->actingAs($manager)->get(route('operator.live-monitoring-center.status'))
            ->assertJsonPath('channels.0.proxy_live', true)->assertJsonPath('channels.0.proxy_dvr', true);

        $reservations->release($first);
        $reservations->reserve($events[1]->id, 'channel-a');
        $manager->liveMonitoringEvents()->sync([$events[1]->id => ['slot' => 1]]);

        $this->actingAs($manager)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonPath('channels.0.event.id', $events[1]->id)
            ->assertJsonPath('channels.0.recording', 'unavailable')
            ->assertJsonPath('channels.0.proxy_live', false)
            ->assertJsonPath('channels.0.proxy_dvr', false)
            ->assertDontSee($recording->sessionId)
            ->assertDontSee($events[0]->home_team);
    }

    public function test_disabled_and_unavailable_modes_return_no_channel_data(): void
    {
        config()->set('media_engine.driver', 'disabled');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonPath('mode', 'disabled')->assertJsonCount(0, 'channels');

        config()->set('media_engine.driver', 'mock');
        app(PersistentMockMediaEngineClient::class)->setAvailable(false);

        $this->actingAs($admin)->get(route('operator.live-monitoring-center.status'))
            ->assertStatus(503)->assertJsonPath('mode', 'unavailable')->assertJsonCount(0, 'channels');
        $this->actingAs($admin)->get(route('operator.live-monitoring-center'))
            ->assertStatus(503)->assertSee('Servis trenutno nije dostupan')->assertDontSee('Mock Channel 1');
    }

    public function test_http_responses_do_not_expose_original_source_or_session_fields(): void
    {
        config()->set('media_engine.driver', 'mock');
        $event = Event::factory()->create(['stream_url' => 'https://original.example.test/private.m3u8']);
        (new ChannelReservationService)->reserve($event->id, 'channel-a');
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$event->id => ['slot' => 1]]);

        foreach (['operator.live-monitoring-center', 'operator.live-monitoring-center.status'] as $route) {
            $this->actingAs($manager)->get(route($route))
                ->assertOk()->assertDontSee('original.example.test')->assertDontSee('private.m3u8')
                ->assertDontSee('service_token')->assertDontSee('original_timeline_id')
                ->assertDontSee('recording_session_id');
        }
    }

    public function test_separate_navigation_is_available_without_changing_legacy_permissions(): void
    {
        config()->set('media_engine.driver', 'mock');

        foreach (['admin', 'live_manager', 'operator', 'stream_operator'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $response = $this->actingAs($user)->get(route('operator.live-monitoring-center'));

            $response->assertOk()
                ->assertSee('Live Monitoring Center')
                ->assertSee('aria-current="page"', false)
                ->assertDontSee('Postojeći 4-stream prikaz');

            if (in_array($role, ['admin', 'live_manager'], true)) {
                $this->actingAs($user)->get(route('operator.workspace', ['section' => 'live-monitoring']))->assertOk();
            } else {
                $this->actingAs($user)->get(route('operator.workspace', ['section' => 'live-monitoring']))->assertNotFound();
            }
        }
    }

    public function test_legacy_monitoring_retains_four_player_slots_and_clips_route(): void
    {
        $manager = User::factory()->create(['role' => 'live_manager']);

        $response = $this->actingAs($manager)->get(route('operator.workspace', ['section' => 'live-monitoring']));

        $response->assertOk()
            ->assertSee('data-live-monitoring', false)
            ->assertSee('data-clips-url="'.route('operator.live-monitoring.clips').'"', false)
            ->assertSee('data-monitor-slot="1"', false)
            ->assertSee('data-monitor-slot="4"', false)
            ->assertSee('data-monitor-video', false)
            ->assertSee('data-monitor-seek', false);
        $this->actingAs($manager)->get(route('operator.live-monitoring.clips'))->assertOk();
    }

    public function test_unsupported_driver_and_mock_outside_development_fail_closed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['unsupported', 'disabled'] as $driver) {
            config()->set('media_engine.driver', $driver);

            $this->actingAs($admin)->get(route('operator.live-monitoring-center.status'))
                ->assertOk()->assertJsonPath('mode', 'disabled')->assertJsonCount(0, 'channels');
            $this->actingAs($admin)->get(route('operator.live-monitoring-center'))
                ->assertOk()->assertSee('Monitoring je isključen')->assertDontSee('Mock Channel 1');
        }

        config()->set('media_engine.driver', 'mock');
        app()->detectEnvironment(fn (): string => 'production');

        $this->actingAs($admin)->get(route('operator.live-monitoring-center.status'))
            ->assertOk()->assertJsonPath('mode', 'disabled')->assertJsonCount(0, 'channels');
        $this->actingAs($admin)->get(route('operator.live-monitoring-center'))
            ->assertOk()->assertSee('Monitoring je isključen')->assertDontSee('Mock Channel 1');
    }
}

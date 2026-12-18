<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\MediaEngine\ChannelMonitoringService;
use App\Services\MediaEngine\ChannelMonitoringSource;
use App\Services\MediaEngine\ChannelReservationService;
use App\Services\MediaEngine\MediaChannelAccess;
use App\Services\MediaEngine\MediaEngineClientInterface;
use App\Services\MediaEngine\MockMediaEngineStateStore;
use App\Services\MediaEngine\PersistentMockMediaEngineClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaChannelFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_ten_channels_and_users_only_their_assigned_reservations(): void
    {
        config()->set('media_engine.driver', 'mock');
        $events = Event::factory()->count(2)->create();
        $reservations = new ChannelReservationService;
        $reservations->reserve($events[0]->id, 'channel-a');
        $reservations->reserve($events[1]->id, 'channel-b');
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$events[0]->id => ['slot' => 1]]);
        $manager->assignedEvents()->attach($events[1]->id);
        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignedEvents()->attach($events[1]->id);
        $unassigned = User::factory()->create(['role' => 'live_manager', 'company_id' => $manager->company_id]);
        $service = app(ChannelMonitoringService::class);

        $this->assertSame(app(MediaEngineClientInterface::class), app(ChannelMonitoringSource::class));
        $this->assertCount(10, $service->visibleChannels($admin));
        $this->assertSame(['channel-a'], array_column($service->visibleChannels($manager), 'id'));
        $this->assertSame(['channel-b'], array_column($service->visibleChannels($operator), 'id'));
        $this->assertSame([], $service->visibleChannels($unassigned));
        $this->assertTrue(app(MediaChannelAccess::class)->canManage($admin));
        $this->assertFalse(app(MediaChannelAccess::class)->canManage($manager));
        $this->assertFalse(app(MediaChannelAccess::class)->canManage($operator));
    }

    public function test_expired_and_guest_users_receive_no_channel_data(): void
    {
        config()->set('media_engine.driver', 'mock');
        $event = Event::factory()->create();
        (new ChannelReservationService)->reserve($event->id, 'channel-a');
        $manager = User::factory()->create(['role' => 'live_manager', 'permission_ends_at' => now()->subSecond()]);
        $manager->liveMonitoringEvents()->attach([$event->id => ['slot' => 1]]);
        $guest = User::factory()->create(['role' => 'guest']);
        $service = app(ChannelMonitoringService::class);

        $this->assertSame([], $service->visibleChannels($manager));
        $this->assertSame([], $service->visibleChannels($guest));
        $this->assertFalse(app(MediaChannelAccess::class)->canManage($manager));
    }

    public function test_disabled_driver_blocks_client_and_monitoring_source(): void
    {
        config()->set('media_engine.driver', 'disabled');

        try {
            app(MediaEngineClientInterface::class);
            $this->fail('Disabled driver must reject the client.');
        } catch (\LogicException $exception) {
            $this->assertSame('Media Engine integration is disabled.', $exception->getMessage());
        }

        $this->expectException(\LogicException::class);
        app(ChannelMonitoringSource::class);
    }

    public function test_reassigned_channel_does_not_expose_previous_events_recording(): void
    {
        config()->set('media_engine.driver', 'mock');
        $events = Event::factory()->count(2)->create();
        $reservations = new ChannelReservationService;
        $first = $reservations->reserve($events[0]->id, 'channel-a');
        $client = app(MediaEngineClientInterface::class);
        $start = $client->startChannel('channel-a', 'start-channel-a', '1');
        $client->completeOperation($start->id);
        $recording = $client->startRecording('channel-a', (string) $events[0]->id, 'record-a');
        $client->completeOperation($recording->id);
        $client->setProxyAvailability('channel-a', true, true);
        $reservations->attachRecording($first, $recording->sessionId, $recording->id);
        $reservations->release($first);
        $reservations->reserve($events[1]->id, 'channel-a');
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$events[1]->id => ['slot' => 1]]);

        $channel = app(ChannelMonitoringService::class)->visibleChannels($manager)[0];

        $this->assertSame($events[1]->id, $channel['event_id']);
        $this->assertNull($channel['recording_session_id']);
        $this->assertNull($channel['original_timeline_id']);
        $this->assertNull($channel['proxy_generation_id']);
        $this->assertFalse($channel['proxy_live_available']);
        $this->assertFalse($channel['proxy_dvr_available']);
        $this->assertSame('unavailable', $channel['recording_state']);
        $this->assertSame($recording->sessionId, $first->recordingSessions()->first()->external_session_id);
    }

    public function test_matching_session_is_visible_but_stopped_database_session_is_not(): void
    {
        config()->set('media_engine.driver', 'mock');
        $event = Event::factory()->create();
        $assignment = (new ChannelReservationService)->reserve($event->id, 'channel-a');
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$event->id => ['slot' => 1]]);
        $client = app(PersistentMockMediaEngineClient::class);
        $start = $client->startChannel('channel-a', 'start-channel', '1');
        $client->completeOperation($start->id);
        $recording = $client->startRecording('channel-a', (string) $event->id, 'record-event');
        $client->completeOperation($recording->id);
        $client->setProxyAvailability('channel-a', true, true);
        $session = (new ChannelReservationService)->attachRecording($assignment, $recording->sessionId, $recording->id);

        $this->assertTrue(app(MediaChannelAccess::class)->canManage($admin));
        $nextRequestMonitoring = new ChannelMonitoringService(
            new PersistentMockMediaEngineClient(new MockMediaEngineStateStore),
            new MediaChannelAccess,
        );
        $visible = $nextRequestMonitoring->visibleChannels($manager)[0];

        $this->assertSame($recording->sessionId, $visible['recording_session_id']);
        $this->assertTrue($visible['proxy_dvr_available']);

        $session->update(['status' => 'completed', 'stopped_at' => now()]);
        $stale = $nextRequestMonitoring->visibleChannels($manager)[0];

        $this->assertNull($stale['recording_session_id']);
        $this->assertFalse($stale['proxy_dvr_available']);
        $this->assertSame('unavailable', $stale['recording_state']);
        $this->assertSame($recording->sessionId, $session->fresh()->external_session_id);
    }

    public function test_mismatched_database_and_mock_session_ids_hide_playback(): void
    {
        config()->set('media_engine.driver', 'mock');
        $event = Event::factory()->create();
        $assignment = (new ChannelReservationService)->reserve($event->id, 'channel-a');
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$event->id => ['slot' => 1]]);
        $client = app(PersistentMockMediaEngineClient::class);
        $start = $client->startChannel('channel-a', 'start', '1');
        $client->completeOperation($start->id);
        $recording = $client->startRecording('channel-a', (string) $event->id, 'record');
        $client->completeOperation($recording->id);
        $client->setProxyAvailability('channel-a', true, true);
        (new ChannelReservationService)->attachRecording($assignment, 'different-session', $recording->id);

        $channel = app(ChannelMonitoringService::class)->visibleChannels($manager)[0];

        $this->assertNull($channel['recording_session_id']);
        $this->assertNull($channel['original_timeline_id']);
        $this->assertFalse($channel['proxy_live_available']);
        $this->assertFalse($channel['proxy_dvr_available']);
        $this->assertSame(['recording_identity_unverified'], $channel['warnings']);
    }

    public function test_proxy_claim_without_verified_session_is_hidden(): void
    {
        config()->set('media_engine.driver', 'mock');
        $event = Event::factory()->create();
        (new ChannelReservationService)->reserve($event->id, 'channel-a');
        $manager = User::factory()->create(['role' => 'live_manager']);
        $manager->liveMonitoringEvents()->attach([$event->id => ['slot' => 1]]);
        app(PersistentMockMediaEngineClient::class)->setProxyAvailability('channel-a', true, true);

        $channel = app(ChannelMonitoringService::class)->visibleChannels($manager)[0];

        $this->assertFalse($channel['proxy_live_available']);
        $this->assertFalse($channel['proxy_dvr_available']);
        $this->assertSame('unavailable', $channel['recording_state']);
    }

    public function test_mock_operation_state_survives_distinct_clients_and_resets_deterministically(): void
    {
        config()->set('media_engine.driver', 'mock');
        $store = new MockMediaEngineStateStore;
        $firstClient = new PersistentMockMediaEngineClient($store);
        $operation = $firstClient->startChannel('channel-a', 'same-start', '1');
        $nextRequestClient = new PersistentMockMediaEngineClient(new MockMediaEngineStateStore);

        $this->assertSame($operation->id, $nextRequestClient->startChannel('channel-a', 'same-start', '1')->id);
        $this->assertSame('accepted', $nextRequestClient->operation($operation->id)->state);
        $nextRequestClient->completeOperation($operation->id);
        $laterRequestClient = new PersistentMockMediaEngineClient(new MockMediaEngineStateStore);
        $this->assertSame('succeeded', $laterRequestClient->operation($operation->id)->state);
        $this->assertSame('running', $laterRequestClient->channel('channel-a')['state']);

        $laterRequestClient->resetScenario();
        $resetClient = new PersistentMockMediaEngineClient(new MockMediaEngineStateStore);
        $this->assertSame('idle', $resetClient->channel('channel-a')['state']);
        $this->assertCount(10, $resetClient->channels());
    }

    public function test_unavailable_mock_stays_unavailable_for_next_client_and_disabled_driver_rejects_store(): void
    {
        config()->set('media_engine.driver', 'mock');
        (new PersistentMockMediaEngineClient(new MockMediaEngineStateStore))->setAvailable(false);
        $nextRequestClient = new PersistentMockMediaEngineClient(new MockMediaEngineStateStore);

        $this->assertFalse($nextRequestClient->health()['healthy']);
        try {
            $nextRequestClient->monitoringChannels();
            $this->fail('Unavailable mock must not return channels.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Media Engine is unavailable.', $exception->getMessage());
        }

        config()->set('media_engine.driver', 'disabled');
        $this->expectException(\LogicException::class);
        $nextRequestClient->health();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\MediaEngine\ChannelMonitoringService;
use App\Services\MediaEngine\ChannelMonitoringSource;
use App\Services\MediaEngine\ChannelReservationService;
use App\Services\MediaEngine\MediaChannelAccess;
use App\Services\MediaEngine\MediaEngineClientInterface;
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
}

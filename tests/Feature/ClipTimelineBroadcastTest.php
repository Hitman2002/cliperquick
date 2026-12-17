<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipTimelineChanged;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClipTimelineBroadcastTest extends TestCase
{
    use DatabaseMigrations;

    public function test_new_clip_broadcasts_after_the_transaction_commits(): void
    {
        $event = Event::factory()->create();
        Queue::fake([BroadcastEvent::class]);

        DB::beginTransaction();
        Clip::factory()->for($event)->create();
        Queue::assertNotPushed(BroadcastEvent::class);
        DB::commit();

        Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job): bool => $job->event instanceof ClipTimelineChanged
            && $job->event->eventId === $event->id);
    }

    public function test_rolled_back_clip_does_not_broadcast(): void
    {
        $event = Event::factory()->create();
        Queue::fake([BroadcastEvent::class]);

        DB::beginTransaction();
        Clip::factory()->for($event)->create();
        DB::rollBack();

        Queue::assertNotPushed(BroadcastEvent::class);
    }

    public function test_clip_status_change_broadcasts_for_its_event(): void
    {
        $event = Event::factory()->create();
        $clip = Clip::factory()->for($event)->create();
        Queue::fake([BroadcastEvent::class]);

        $clip->update(['status' => ClipStatus::Approved]);

        Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job): bool => $job->event instanceof ClipTimelineChanged
            && $job->event->eventId === $event->id);
    }

    public function test_operator_can_subscribe_to_an_existing_event(): void
    {
        $event = Event::factory()->create();
        $this->configureBroadcaster();

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->post('/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-events.{$event->id}.clips",
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_new_workspace_roles_can_subscribe_to_an_existing_event(): void
    {
        $event = Event::factory()->create();
        $this->configureBroadcaster();

        foreach (['live_manager', 'stream_operator'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->post('/broadcasting/auth', [
                    'socket_id' => '123.456',
                    'channel_name' => "private-events.{$event->id}.clips",
                ])
                ->assertOk()
                ->assertJsonStructure(['auth']);
        }
    }

    public function test_admin_cannot_subscribe_to_event_clips(): void
    {
        $event = Event::factory()->create();
        $this->configureBroadcaster();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-events.{$event->id}.clips",
            ])
            ->assertForbidden();
    }

    public function test_event_detail_exposes_the_public_websocket_settings(): void
    {
        Http::fake();
        $event = Event::factory()->create(['stream_url' => 'https://video.example.test/match.m3u8']);
        config([
            'broadcasting.connections.reverb.key' => 'test-public-key',
            'broadcasting.connections.reverb.options.host' => 'cliperquick.example',
            'broadcasting.connections.reverb.options.port' => 443,
            'broadcasting.connections.reverb.options.scheme' => 'https',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('data-event-id="'.$event->id.'"', false)
            ->assertSee('data-reverb-key="test-public-key"', false)
            ->assertSee('data-reverb-host="cliperquick.example"', false);
    }

    public function test_guest_cannot_subscribe_to_event_clips(): void
    {
        $event = Event::factory()->create();
        $this->configureBroadcaster();

        $this->post('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => "private-events.{$event->id}.clips",
        ])->assertForbidden();
    }

    private function configureBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
    }
}

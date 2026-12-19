<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\MediaEngine\ChannelReservationService;
use App\Services\MediaEngine\PersistentMockMediaEngineClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMediaChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_ten_channels_and_a_channel_detail(): void
    {
        config()->set('media_engine.driver', 'mock');
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create([
            'home_team' => 'Radnički',
            'away_team' => 'Vojvodina',
            'competition' => 'Superliga',
            'stream_url' => 'https://secret.example/original.m3u8',
        ]);
        (new ChannelReservationService)->reserve($event->id, 'channel-a');

        $this->actingAs($admin)->get(route('admin.media-channels.index'))
            ->assertOk()
            ->assertSee('Kanali <span class="text-[#c8ff45]">(10)</span>', false)
            ->assertSee('Mock Channel 1')
            ->assertSee('Mock Channel 10')
            ->assertSee('Radnički')
            ->assertDontSee('secret.example');

        $this->actingAs($admin)->get(route('admin.media-channels.show', ['channelId' => 'channel-a']))
            ->assertOk()
            ->assertSee('Superliga')
            ->assertSee('SRT Caller / Listener')
            ->assertSee('Stream ID')
            ->assertSee('Nije dostupno')
            ->assertDontSee('secret.example')
            ->assertDontSee('passphrase');
    }

    public function test_only_active_admin_can_use_both_direct_http_routes(): void
    {
        config()->set('media_engine.driver', 'mock');

        $this->get('/admin/media-channels')->assertRedirect(route('login'));
        $this->get('/admin/media-channels/channel-a')->assertRedirect(route('login'));

        foreach (['operator', 'stream_operator', 'live_manager'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/admin/media-channels')->assertForbidden();
            $this->actingAs($user)->get('/admin/media-channels/channel-a')->assertForbidden();
        }

        $expired = User::factory()->create([
            'role' => 'admin',
            'permission_ends_at' => now()->subMinute(),
        ]);
        $this->actingAs($expired)->get('/admin/media-channels')->assertRedirect(route('login'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin/media-channels/channel-z')->assertNotFound();
    }

    public function test_disabled_and_unavailable_engine_have_explicit_states(): void
    {
        config()->set('media_engine.driver', 'disabled');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.media-channels.index'))
            ->assertOk()
            ->assertSee('Media Engine je isključen')
            ->assertDontSee('Mock Channel 1');

        config()->set('media_engine.driver', 'mock');
        app(PersistentMockMediaEngineClient::class)->setAvailable(false);
        $this->actingAs($admin)->get(route('admin.media-channels.index'))
            ->assertStatus(503)
            ->assertSee('Media Engine nije dostupan')
            ->assertDontSee('Mock Channel 1');
    }
}

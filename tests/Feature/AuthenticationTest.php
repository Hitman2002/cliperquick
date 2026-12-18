<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_login_and_cannot_open_dashboard(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Prijavite se')
            ->assertSee('Remember me')
            ->assertSee('Forgot password?');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_admin_logs_in_to_shared_workspace_and_opens_admin_tabs(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'Password123!']);

        $this->post('/login', ['email' => $admin->email, 'password' => 'Password123!'])
            ->assertRedirect('/operator/events');

        $this->assertAuthenticatedAs($admin);
        $this->get('/dashboard')->assertRedirect('/operator/events');
        $this->get('/operator/events')->assertOk()
            ->assertSee('title="Events"', false)
            ->assertSee('title="Kreiraj event"', false)
            ->assertSee('title="Dodela streamova"', false);
        $this->get(route('admin.events.create'))->assertOk()
            ->assertSee('data-event-form', false)
            ->assertSee('Direktan HLS URL')
            ->assertSee('aria-current="page"', false);
        $this->get('/admin')->assertRedirect(route('admin.events.create'));
        $this->get('/admin/live-monitoring')->assertOk()
            ->assertSee('id="operator-navigation"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_remember_me_creates_a_persistent_login_token(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => 'Password123!',
            'remember_token' => null,
        ]);

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'Password123!',
            'remember' => '1',
        ])->assertRedirect('/operator/events');

        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull($admin->fresh()->remember_token);
    }

    public function test_operator_cannot_open_admin_page(): void
    {
        $operator = User::factory()->create(['role' => 'operator', 'password' => 'Password123!']);

        $this->actingAs($operator)->get('/dashboard')->assertRedirect('/operator/events');
        $this->actingAs($operator)->get('/operator/events')->assertOk();
        $this->actingAs($operator)->get('/admin')->assertForbidden();
        $this->actingAs($operator)->get(route('admin.events.create'))->assertForbidden();
    }

    public function test_live_manager_logs_in_to_monitoring_and_cannot_open_operator_sections(): void
    {
        $liveManager = User::factory()->create(['role' => 'live_manager', 'password' => 'Password123!']);

        $this->post('/login', ['email' => $liveManager->email, 'password' => 'Password123!'])
            ->assertRedirect('/operator/live-monitoring');

        $this->assertAuthenticatedAs($liveManager);
        $this->get('/dashboard')->assertRedirect('/operator/live-monitoring');
        $this->get('/operator/live-monitoring')->assertOk()->assertSee('Live Monitoring');
        $this->get('/operator/events')->assertNotFound();
        $this->get('/operator/streams')->assertNotFound();
        $this->get('/operator/profile')->assertOk()->assertSee('Live Manager');
        $this->get('/admin')->assertForbidden();
    }

    public function test_stream_operator_logs_in_to_existing_workspace_without_admin_access(): void
    {
        $streamOperator = User::factory()->create(['role' => 'stream_operator', 'password' => 'Password123!']);

        $this->post('/login', ['email' => $streamOperator->email, 'password' => 'Password123!'])
            ->assertRedirect('/operator/events');

        $this->assertAuthenticatedAs($streamOperator);
        $this->get('/operator/events')->assertOk()->assertSee('Operator prenosa');
        $this->get('/admin')->assertForbidden();
    }

    public function test_live_monitoring_tab_and_page_are_available_to_live_manager_and_admin(): void
    {
        $liveManager = User::factory()->create(['role' => 'live_manager']);

        $this->actingAs($liveManager)->get('/operator/live-monitoring')
            ->assertOk()
            ->assertSee('title="Live Monitoring"', false);
        $this->actingAs($liveManager)->get('/operator/live-monitoring')
            ->assertOk()
            ->assertSee('Live Monitoring')
            ->assertSee('aria-current="page"', false);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/operator/live-monitoring')->assertOk();

        foreach (['operator', 'stream_operator'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get('/operator/events')
                ->assertOk()
                ->assertDontSee('title="LiveMonitroing"', false);
            $this->actingAs($user)->get('/operator/live-monitoring')->assertNotFound();
        }
    }

    public function test_wrong_password_is_rejected_and_logout_ends_session(): void
    {
        $user = User::factory()->create(['password' => 'Password123!']);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'Password123!'])
            ->assertRedirect('/operator/events');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_operator_sidebar_opens_each_workspace_section(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        foreach (['events', 'clipers-combo', 'storage-box', 'streams'] as $section) {
            $this->actingAs($operator)->get("/operator/{$section}")
                ->assertOk()
                ->assertSee('aria-current="page"', false)
                ->assertDontSee('title="Profile"', false)
                ->assertDontSee('title="Settings"', false);
        }

        $this->actingAs($operator)->get('/operator/profile')
            ->assertOk()
            ->assertSee($operator->email);
        $this->actingAs($operator)->get('/operator/settings')->assertNotFound();
        $this->actingAs($operator)->get('/operator/unknown')->assertNotFound();
    }

    public function test_admin_can_open_shared_workspace_and_submit_event_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/operator/events')->assertOk();
        $this->actingAs($admin)->post(route('operator.events.store'), [])->assertSessionHasErrors('event_date');
    }
}

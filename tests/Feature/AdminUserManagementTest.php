<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_edit_all_account_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'operator', 'invitation_pending' => true]);
        $company = Company::factory()->create(['max_users' => 5]);

        $this->actingAs($admin)->patch(route('admin.users.update', $user), [
            'first_name' => 'Milica', 'last_name' => 'Petrović',
            'email' => 'milica@example.com', 'password' => 'new-password-123',
            'company_id' => $company->id, 'role' => 'live_manager',
            'permission_starts_at' => '2026-12-15T10:00',
            'permission_ends_at' => '2026-12-16T10:00',
        ])->assertRedirect(route('admin.administration.index'));

        $user->refresh();
        $this->assertSame('Milica Petrović', $user->name);
        $this->assertSame('Milica', $user->first_name);
        $this->assertSame('Petrović', $user->last_name);
        $this->assertSame('milica@example.com', $user->email);
        $this->assertSame($company->id, $user->company_id);
        $this->assertSame('live_manager', $user->role);
        $this->assertSame('2026-12-15 09:00:00', $user->permission_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 09:00:00', $user->permission_ends_at->format('Y-m-d H:i:s'));
        $this->assertTrue(Hash::check('new-password-123', $user->password));
        $this->assertFalse($user->invitation_pending);
    }

    public function test_admin_cannot_exceed_company_limit_or_set_reversed_access_dates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $fullCompany = Company::factory()->create(['max_users' => 1]);
        User::factory()->create(['company_id' => $fullCompany->id]);

        $input = [
            'first_name' => 'Nikola', 'last_name' => 'Nikolić',
            'email' => $user->email, 'company_id' => $fullCompany->id, 'role' => 'operator',
        ];

        $this->actingAs($admin)->from(route('admin.administration.index'))
            ->patch(route('admin.users.update', $user), $input)
            ->assertSessionHasErrors('company_id');

        $this->patch(route('admin.users.update', $user), array_merge($input, [
            'company_id' => $user->company_id,
            'permission_starts_at' => '2026-12-16T10:00',
            'permission_ends_at' => '2026-12-15T10:00',
        ]))->assertSessionHasErrors('permission_ends_at');

        $this->assertNotSame($fullCompany->id, $user->fresh()->company_id);
    }

    public function test_access_dates_block_login_and_end_existing_access(): void
    {
        $user = User::factory()->create([
            'email' => 'limited@example.com',
            'permission_starts_at' => '2026-12-16 00:00:00',
        ]);

        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(12, 0));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('operator.workspace', ['section' => 'events']));

        $user->update(['permission_ends_at' => '2026-12-16 13:00:00']);
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(14, 0));
        $this->app['auth']->forgetGuards();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_delete_soft_deletes_user_and_removes_sessions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'deleted-user-session', 'user_id' => $user->id,
            'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.administration.index'));

        $this->assertSoftDeleted($user);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_only_admin_can_edit_or_delete_and_admin_cannot_delete_self(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->patch(route('admin.users.update', $admin), [])->assertForbidden();
        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();

        $this->actingAs($admin)->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('delete');
        $this->assertNotSoftDeleted($admin);
    }
}

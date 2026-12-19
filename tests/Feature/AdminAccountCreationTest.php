<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminAccountCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_company_and_immediate_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.companies.store'), [
            'name' => 'Nova firma', 'max_users' => 2,
        ])->assertRedirect(route('admin.administration.index'));

        $company = Company::query()->where('name', 'Nova firma')->firstOrFail();

        $this->post(route('admin.users.store'), [
            'first_name' => 'Jovana', 'last_name' => 'Jovanović',
            'email' => 'jovana@example.com', 'password' => 'secure-password',
            'company_id' => $company->id, 'role' => 'operator',
            'permission_starts_at' => '2026-12-15T10:00',
            'permission_ends_at' => '2026-12-16T10:00',
        ])->assertRedirect(route('admin.administration.index'));

        $user = User::query()->where('email', 'jovana@example.com')->firstOrFail();
        $this->assertSame('Jovana Jovanović', $user->name);
        $this->assertSame($company->id, $user->company_id);
        $this->assertSame('2026-12-15 09:00:00', $user->permission_starts_at->format('Y-m-d H:i:s'));
        $this->assertFalse($user->invitation_pending);
    }

    public function test_company_limit_and_invalid_period_prevent_new_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create(['max_users' => 1]);
        User::factory()->create(['company_id' => $company->id]);

        $input = [
            'first_name' => 'Petar', 'email' => 'petar@example.com',
            'password' => 'secure-password', 'company_id' => $company->id,
            'role' => 'operator',
        ];

        $this->actingAs($admin)->post(route('admin.users.store'), $input)
            ->assertSessionHasErrors('company_id');

        $this->post(route('admin.users.store'), array_merge($input, [
            'permission_starts_at' => '2026-12-16T10:00',
            'permission_ends_at' => '2026-12-15T10:00',
        ]))->assertSessionHasErrors('permission_ends_at');

        $this->assertDatabaseMissing('users', ['email' => 'petar@example.com']);
    }

    public function test_invited_account_cannot_login_until_password_is_set(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();

        $this->actingAs($admin)->post(route('admin.users.invite'), [
            'email' => 'invitee@example.com', 'company_id' => $company->id,
            'role' => 'operator',
        ])->assertRedirect(route('admin.administration.index'));

        $invitee = User::query()->where('email', 'invitee@example.com')->firstOrFail();
        $this->assertTrue($invitee->invitation_pending);

        $token = null;
        Notification::assertSentTo($invitee, ResetPassword::class, function (ResetPassword $notification) use (&$token, $invitee): bool {
            $token = $notification->token;

            return $notification->toMail($invitee)->subject === 'Pozivnica za CliperQuick';
        });

        $this->assertNotNull($token);
        $this->actingAs($invitee)->get(route('dashboard'))->assertRedirect(route('login'));

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $invitee->email,
            'password' => 'chosen-password', 'password_confirmation' => 'chosen-password',
        ])->assertRedirect(route('login'));

        $this->assertFalse($invitee->fresh()->invitation_pending);
        $this->post(route('login.store'), [
            'email' => $invitee->email, 'password' => 'chosen-password',
        ])->assertRedirect(route('operator.workspace', ['section' => 'events']));
    }

    public function test_operator_cannot_create_companies_users_or_invitations(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->post(route('admin.companies.store'), [])->assertForbidden();
        $this->post(route('admin.users.store'), [])->assertForbidden();
        $this->post(route('admin.users.invite'), [])->assertForbidden();
    }

    public function test_admin_page_has_working_forms_and_export_link(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.administration.index'))
            ->assertOk()
            ->assertSee('action="'.route('admin.companies.store').'"', false)
            ->assertSee('action="'.route('admin.users.store').'"', false)
            ->assertSee('action="'.route('admin.users.invite').'"', false)
            ->assertSee(route('admin.administration.export'));
    }
}

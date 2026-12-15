<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_every_account_and_whether_its_session_is_current(): void
    {
        $this->travelTo(now()->startOfMinute());
        $admin = User::factory()->create(['name' => 'M Admin', 'role' => 'admin']);
        $activeUser = User::factory()->create(['name' => 'A Active', 'role' => 'operator']);
        $inactiveUser = User::factory()->create(['name' => 'Z Inactive', 'role' => 'live_manager']);
        $activeSince = now()->subMinutes(config('session.lifetime'))->timestamp;

        DB::table('sessions')->insert([
            ['id' => 'active-session', 'user_id' => $activeUser->id, 'payload' => '', 'last_activity' => $activeSince],
            ['id' => 'expired-session', 'user_id' => $inactiveUser->id, 'payload' => '', 'last_activity' => $activeSince - 1],
        ]);

        $this->actingAs($admin)->get(route('admin.administration.index'))
            ->assertOk()
            ->assertSeeTextInOrder(['A Active', $activeUser->email, 'Operator', 'Aktivan'])
            ->assertSeeTextInOrder(['Z Inactive', $inactiveUser->email, 'Live Manager', 'Neaktivan'])
            ->assertSee($admin->email)
            ->assertSee('aria-current="page"', false);
    }

    public function test_only_admin_can_view_administration(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->get(route('admin.administration.index'))->assertRedirect(route('login'));
        $this->actingAs($operator)->get(route('admin.administration.index'))->assertForbidden();
        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'events']))
            ->assertDontSee('title="Administration"', false);
    }
}

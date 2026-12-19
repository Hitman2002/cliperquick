<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_company_owns_its_users(): void
    {
        $company = Company::factory()->create(['max_users' => 10]);
        $user = User::factory()->for($company)->create();

        $this->assertSame($company->id, $user->company->id);
        $this->assertSame([$user->id], $company->users()->pluck('id')->all());
        $this->assertSame(10, $company->max_users);
    }

    public function test_a_user_cannot_be_created_without_a_company(): void
    {
        $this->expectException(QueryException::class);

        User::factory()->create(['company_id' => null]);
    }

    public function test_a_user_cannot_reference_a_missing_company(): void
    {
        $this->expectException(QueryException::class);

        User::factory()->create(['company_id' => 999999]);
    }
}

<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $this->call(CompanySeeder::class);
        $company = Company::query()->where('name', 'CliperQuick')->firstOrFail();

        User::updateOrCreate(
            ['email' => 'admin@kliper.test'],
            ['name' => 'Test Admin', 'role' => 'admin', 'password' => 'Password123!', 'company_id' => $company->id],
        );

        User::updateOrCreate(
            ['email' => 'operator@kliper.test'],
            ['name' => 'Test Operator', 'role' => 'operator', 'password' => 'Password123!', 'company_id' => $company->id],
        );

    }
}

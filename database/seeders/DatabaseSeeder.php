<?php

namespace Database\Seeders;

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

        User::updateOrCreate(
            ['email' => 'admin@kliper.test'],
            ['name' => 'Test Admin', 'role' => 'admin', 'password' => 'Password123!'],
        );

        User::updateOrCreate(
            ['email' => 'operator@kliper.test'],
            ['name' => 'Test Operator', 'role' => 'operator', 'password' => 'Password123!'],
        );

    }
}

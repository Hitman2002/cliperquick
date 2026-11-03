<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Event::factory()->count(10)->finished()->create();
        Event::factory()->count(2)->live()->create();
        Event::factory()->count(8)->create();
    }
}

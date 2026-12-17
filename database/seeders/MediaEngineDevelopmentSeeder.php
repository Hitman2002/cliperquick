<?php

namespace Database\Seeders;

use App\Models\MediaEngineAssignment;
use App\Models\MediaEngineRecordingSession;
use Illuminate\Database\Seeder;

class MediaEngineDevelopmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $assignment = MediaEngineAssignment::factory()->create();
        MediaEngineRecordingSession::factory()->for($assignment, 'assignment')->create();
    }
}

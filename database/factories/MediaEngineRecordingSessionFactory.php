<?php

namespace Database\Factories;

use App\Models\MediaEngineAssignment;
use App\Models\MediaEngineRecordingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaEngineRecordingSession>
 */
class MediaEngineRecordingSessionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_engine_assignment_id' => MediaEngineAssignment::factory(),
            'external_session_id' => 'mock-session-'.fake()->unique()->uuid(),
            'status' => 'accepted',
            'start_operation_id' => 'mock-operation-'.fake()->uuid(),
        ];
    }
}

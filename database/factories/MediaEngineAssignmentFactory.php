<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\MediaEngineAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaEngineAssignment>
 */
class MediaEngineAssignmentFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(function (MediaEngineAssignment $assignment): void {
            $assignment->update(['active_event_id' => $assignment->event_id]);
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $channelId = 'mock-channel-'.fake()->unique()->uuid();

        return [
            'event_id' => Event::factory(),
            'channel_id' => $channelId,
            'active_channel_key' => $channelId,
            'active_event_id' => null,
            'status' => 'reserved',
        ];
    }
}

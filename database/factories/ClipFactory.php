<?php

namespace Database\Factories;

use App\ClipType;
use App\Models\Clip;
use App\Models\Event;
use App\Sport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Clip>
 */
class ClipFactory extends Factory
{
    /**
     * @var array<int, string>
     */
    protected array $players = [
        'Rice D.', 'Mbappe K.', 'Cherki R.', 'Rashford M.', 'Kane H.',
        'Saka B.', 'Griezmann A.', 'Bellingham J.', 'Pedri', 'Musiala J.',
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(ClipType::forSport(Sport::Football));

        return [
            'event_id' => Event::factory(),
            'type' => $type,
            'is_replay' => $type !== ClipType::Kickoff && fake()->boolean(20),
            'team_name' => null,
            'player_name' => $type === ClipType::Kickoff ? null : fake()->randomElement($this->players),
            'minute' => $type === ClipType::Kickoff ? null : fake()->numberBetween(1, 90),
            'home_score_at_clip' => $type === ClipType::Kickoff ? null : fake()->numberBetween(0, 3),
            'away_score_at_clip' => $type === ClipType::Kickoff ? null : fake()->numberBetween(0, 3),
            'rating' => fake()->numberBetween(1, 10),
            'duration_seconds' => fake()->numberBetween(6, 35),
            'video_path' => null,
            'occurred_at' => now(),
        ];
    }

    /**
     * Indicate that this clip is the kickoff moment of its match.
     */
    public function kickoff(): static
    {
        return $this->state(fn () => [
            'type' => ClipType::Kickoff,
            'is_replay' => false,
            'team_name' => null,
            'player_name' => null,
            'minute' => null,
            'home_score_at_clip' => null,
            'away_score_at_clip' => null,
            'duration_seconds' => fake()->numberBetween(5, 15),
        ]);
    }
}

<?php

namespace Database\Factories;

use App\EventStatus;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @var array<int, string>
     */
    protected array $teams = [
        'Spain', 'Argentina', 'France', 'England', 'Brazil', 'Germany',
        'Portugal', 'Netherlands', 'Italy', 'Croatia', 'Belgium', 'Morocco',
    ];

    /**
     * @var array<int, string>
     */
    protected array $competitions = [
        'World Cup 2026', 'Champions League', 'Premier League', 'La Liga', 'Copa America',
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$homeTeam, $awayTeam] = fake()->randomElements($this->teams, 2);

        return [
            'competition' => fake()->randomElement($this->competitions),
            'home_team' => $homeTeam,
            'away_team' => $awayTeam,
            'home_score' => null,
            'away_score' => null,
            'home_penalties' => null,
            'away_penalties' => null,
            'status' => EventStatus::Scheduled,
            'went_to_extra_time' => false,
            'kickoff_at' => fake()->dateTimeBetween('now', '+1 month'),
        ];
    }

    /**
     * Indicate that the event has already finished, with a final score.
     */
    public function finished(): static
    {
        return $this->state(function (array $attributes) {
            $wentToExtraTime = fake()->boolean(15);
            $wentToPenalties = $wentToExtraTime && fake()->boolean(40);

            return [
                'status' => EventStatus::Finished,
                'kickoff_at' => fake()->dateTimeBetween('-2 months', 'now'),
                'home_score' => fake()->numberBetween(0, 4),
                'away_score' => fake()->numberBetween(0, 4),
                'went_to_extra_time' => $wentToExtraTime,
                'home_penalties' => $wentToPenalties ? fake()->numberBetween(2, 5) : null,
                'away_penalties' => $wentToPenalties ? fake()->numberBetween(2, 5) : null,
            ];
        });
    }

    /**
     * Indicate that the event is currently live.
     */
    public function live(): static
    {
        return $this->state(fn () => [
            'status' => EventStatus::Live,
            'kickoff_at' => now()->subMinutes(fake()->numberBetween(1, 80)),
            'home_score' => fake()->numberBetween(0, 3),
            'away_score' => fake()->numberBetween(0, 3),
        ]);
    }
}

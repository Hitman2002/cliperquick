<?php

namespace Database\Seeders;

use App\ClipType;
use App\Models\Event;
use Illuminate\Database\Seeder;

class ClipSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Event::all()->each(function (Event $event) {
            $event->clips()->create(array_merge(
                ['occurred_at' => $event->kickoff_at],
                ['minute' => null, 'type' => ClipType::Kickoff, 'is_replay' => false, 'team_name' => null, 'player_name' => null,
                    'home_score_at_clip' => null, 'away_score_at_clip' => null, 'rating' => 1, 'duration_seconds' => fake()->numberBetween(5, 15)],
            ));

            collect()->times(fake()->numberBetween(3, 6))->each(function () use ($event) {
                $type = fake()->randomElement([ClipType::Goal, ClipType::BigChance, ClipType::Chance, ClipType::Card, ClipType::Save]);
                $isReplay = fake()->boolean(25);
                $team = fake()->randomElement([$event->home_team, $event->away_team]);

                $event->clips()->create([
                    'type' => $type,
                    'is_replay' => $isReplay,
                    'team_name' => $team,
                    'player_name' => fake()->randomElement([
                        'Rice D.', 'Mbappe K.', 'Cherki R.', 'Rashford M.', 'Kane H.',
                        'Saka B.', 'Griezmann A.', 'Bellingham J.', 'Pedri', 'Musiala J.',
                    ]),
                    'minute' => fake()->numberBetween(1, 90),
                    'home_score_at_clip' => fake()->numberBetween(0, 3),
                    'away_score_at_clip' => fake()->numberBetween(0, 3),
                    'rating' => fake()->numberBetween(1, 10),
                    'duration_seconds' => fake()->numberBetween(6, 35),
                    'occurred_at' => $event->kickoff_at,
                ]);
            });
        });
    }
}

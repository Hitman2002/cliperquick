<?php

namespace Tests\Unit;

use App\Services\ClipTagBuilder;
use PHPUnit\Framework\TestCase;

class ClipTagBuilderTest extends TestCase
{
    public function test_tags_are_grouped_without_losing_their_values(): void
    {
        $player = ['key' => 'player', 'label' => 'Igrač', 'value' => 'Pedri'];
        $team = ['key' => 'team', 'label' => 'Tim', 'value' => 'Spain'];
        $variant = ['key' => 'variant', 'label' => 'Verzija', 'value' => 'replay'];
        $height = ['key' => 'height', 'label' => 'Visina', 'value' => '174 cm'];
        $legacy = ['label' => 'Grupa', 'value' => '123'];

        $groups = ClipTagBuilder::groups([$player, $team, $variant, $height, $legacy]);

        $this->assertSame([
            ['key' => 'clip', 'label' => 'Klip', 'tags' => [$variant, $legacy]],
            ['key' => 'match', 'label' => 'Utakmica', 'tags' => [$team]],
            ['key' => 'player', 'label' => 'Igrač', 'tags' => [$player, $height]],
        ], $groups);
    }

    public function test_empty_groups_are_not_displayed(): void
    {
        $this->assertSame([], ClipTagBuilder::groups([]));
        $this->assertSame([
            ['key' => 'match', 'label' => 'Utakmica', 'tags' => [
                ['key' => 'competition', 'label' => 'Takmičenje', 'value' => 'Premier League'],
            ]],
        ], ClipTagBuilder::groups([
            ['key' => 'competition', 'label' => 'Takmičenje', 'value' => 'Premier League'],
        ]));
    }
}

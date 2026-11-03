<?php

namespace App;

enum ClipType: string
{
    case Kickoff = 'kickoff';
    case Goal = 'goal';
    case BigChance = 'big_chance';
    case Chance = 'chance';
    case Card = 'card';
    case Save = 'save';
    case DisallowedGoal = 'disallowed_goal';
    case ShotOffTarget = 'shot_off_target';
    case ShotBlocked = 'shot_blocked';
    case Var = 'var';
    case RedCard = 'red_card';

    public function label(): string
    {
        return match ($this) {
            self::Kickoff => 'Početak utakmice',
            self::Goal => 'Gol',
            self::BigChance => 'Velika šansa',
            self::Chance => 'Šansa',
            self::Card => 'Karton',
            self::Save => 'Odbrana',
            self::DisallowedGoal => 'Poništen gol',
            self::ShotOffTarget => 'Šut van okvira',
            self::ShotBlocked => 'Blokiran šut',
            self::Var => 'VAR provera',
            self::RedCard => 'Crveni karton',
        };
    }
}

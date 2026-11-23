<?php

namespace App;

enum Sport: string
{
    case Football = 'football';
    case Basketball = 'basketball';

    public function label(): string
    {
        return match ($this) {
            self::Football => 'Fudbal',
            self::Basketball => 'Košarka',
        };
    }
}

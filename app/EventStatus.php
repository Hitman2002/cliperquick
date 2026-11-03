<?php

namespace App;

enum EventStatus: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Zakazano',
            self::Live => 'Uživo',
            self::Finished => 'Završeno',
        };
    }
}

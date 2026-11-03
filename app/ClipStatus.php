<?php

namespace App;

enum ClipStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Na čekanju',
            self::Approved => 'Odobreno',
            self::Declined => 'Odbijeno',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-slate-100 text-slate-600',
            self::Approved => 'bg-emerald-100 text-emerald-700',
            self::Declined => 'bg-rose-100 text-rose-700',
        };
    }
}

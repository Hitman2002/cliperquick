<?php

namespace App;

enum ClipStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Approved = 'approved';
    case Declined = 'declined';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Na čekanju',
            self::Processing => 'Obrada u toku',
            self::Approved => 'Odobreno',
            self::Declined => 'Odbijeno',
            self::Failed => 'Obrada nije uspela',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-slate-100 text-slate-600',
            self::Processing => 'bg-amber-100 text-amber-700',
            self::Approved => 'bg-emerald-100 text-emerald-700',
            self::Declined => 'bg-rose-100 text-rose-700',
            self::Failed => 'bg-rose-100 text-rose-700',
        };
    }
}

<?php

namespace App\Enums;

enum PeriodStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Closed => 'Ditutup (menunggu review)',
            self::Locked => 'Terkunci',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Open => 'emerald',
            self::Closed => 'amber',
            self::Locked => 'zinc',
        };
    }

    public function allowsInput(): bool
    {
        return $this === self::Open;
    }
}

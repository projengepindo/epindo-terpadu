<?php

namespace App\Enums;

enum RescheduleStatus: string
{
    case Pending = 'Pending';
    case Approved = 'Approved';
    case Rejected = 'Rejected';

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-purple-100 text-purple-800 border-purple-300',
            self::Approved => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            self::Rejected => 'bg-rose-100 text-rose-800 border-rose-300',
        };
    }
}

<?php

namespace App\Enums;

enum Polarity: string
{
    case Max = 'max';
    case Min = 'min';
    case Stabilize = 'stabilize';

    public function label(): string
    {
        return match ($this) {
            self::Max => 'Semakin tinggi semakin baik',
            self::Min => 'Semakin rendah semakin baik',
            self::Stabilize => 'Mendekati target (stabil)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Max => 'Max',
            self::Min => 'Min',
            self::Stabilize => 'Stabil',
        };
    }

    /**
     * Hitung rasio pencapaian terhadap target (belum di-cap).
     */
    public function achievement(float $target, float $actual): float
    {
        if ($target == 0.0) {
            return $actual == 0.0 ? 1.0 : 0.0;
        }

        return match ($this) {
            self::Max => $actual / $target,
            self::Min => $actual == 0.0 ? 2.0 : $target / $actual,
            self::Stabilize => 1 - (abs($actual - $target) / abs($target)),
        };
    }
}

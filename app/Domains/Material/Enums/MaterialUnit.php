<?php

namespace App\Domains\Material\Enums;

/**
 * Material units. Stored values follow the phase 2 contract (Indonesian unit names are data, not code).
 */
enum MaterialUnit: string
{
    case Kg = 'kg';
    case Bar = 'batang';
    case Pcs = 'pcs';
    case Meter = 'meter';
    case Sheet = 'lembar';
    case Liter = 'liter';
    case Set = 'set';
    case Roll = 'roll';

    public function label(): string
    {
        return match ($this) {
            self::Kg => __('Kg'),
            self::Bar => __('Bar'),
            self::Pcs => __('Pcs'),
            self::Meter => __('Meter'),
            self::Sheet => __('Sheet'),
            self::Liter => __('Liter'),
            self::Set => __('Set'),
            self::Roll => __('Roll'),
        };
    }
}

<?php

namespace App\Domains\Shared\Enums;

enum DiscountType: string
{
    case Nominal = 'nominal';
    case Percentage = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::Nominal => __('Fixed amount'),
            self::Percentage => __('Percentage'),
        };
    }
}

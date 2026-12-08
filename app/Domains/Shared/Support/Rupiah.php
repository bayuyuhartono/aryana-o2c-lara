<?php

namespace App\Domains\Shared\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Rupiah amount helper. All amounts are stored and calculated in whole rupiah (no cents),
 * rounded half up, and never use floats.
 */
final class Rupiah
{
    public const int SCALE = 0;

    public const RoundingMode ROUNDING = RoundingMode::HalfUp;

    /**
     * Convert a number (string/int/BigNumber) to a whole rupiah amount.
     */
    public static function of(BigNumber|int|string $amount): BigDecimal
    {
        return BigDecimal::of($amount)->toScale(self::SCALE, self::ROUNDING);
    }

    public static function zero(): BigDecimal
    {
        return BigDecimal::zero();
    }

    /**
     * Display format, e.g. "Rp 1.234.567" or "-Rp 1.500".
     */
    public static function format(BigNumber|int|string $amount): string
    {
        $rupiah = self::of($amount);
        $digits = $rupiah->abs()->toString();
        $grouped = strrev(implode('.', str_split(strrev($digits), 3)));

        return ($rupiah->isNegative() ? '-' : '').'Rp '.$grouped;
    }
}

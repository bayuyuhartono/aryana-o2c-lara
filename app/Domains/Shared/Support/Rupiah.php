<?php

namespace App\Domains\Shared\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Helper nominal Rupiah. Semua nominal disimpan dan dihitung dalam rupiah utuh (tanpa sen),
 * dibulatkan setengah ke atas, dan tidak pernah memakai float.
 */
final class Rupiah
{
    public const int SCALE = 0;

    public const RoundingMode ROUNDING = RoundingMode::HalfUp;

    /**
     * Ubah angka (string/int/BigNumber) menjadi nominal rupiah utuh.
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
     * Format untuk tampilan, mis. "Rp 1.234.567" atau "-Rp 1.500".
     */
    public static function format(BigNumber|int|string $amount): string
    {
        $rupiah = self::of($amount);
        $digits = $rupiah->abs()->toString();
        $grouped = strrev(implode('.', str_split(strrev($digits), 3)));

        return ($rupiah->isNegative() ? '-' : '').'Rp '.$grouped;
    }
}

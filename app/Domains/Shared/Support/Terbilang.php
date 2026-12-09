<?php

namespace App\Domains\Shared\Support;

use InvalidArgumentException;

/**
 * An amount in words, in Indonesian, as printed on receipts ("terbilang"). The output is Indonesian
 * text on purpose (approved language exception).
 */
final class Terbilang
{
    private const array UNITS = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    private const array SCALES = [
        1_000_000_000_000_000_000 => 'kuintiliun',
        1_000_000_000_000_000 => 'kuadriliun',
        1_000_000_000_000 => 'triliun',
        1_000_000_000 => 'miliar',
        1_000_000 => 'juta',
    ];

    /**
     * 1250500 → "satu juta dua ratus lima puluh ribu lima ratus rupiah".
     */
    public static function rupiah(int $amount): string
    {
        if ($amount === PHP_INT_MIN) {
            throw new InvalidArgumentException('Amount out of range.');
        }

        return trim(($amount < 0 ? 'minus ' : '').self::words(abs($amount))).' rupiah';
    }

    /**
     * The number in words, without the currency.
     */
    public static function words(int $number): string
    {
        if ($number === 0) {
            return 'nol';
        }

        return trim(self::spell($number));
    }

    private static function spell(int $number): string
    {
        if ($number < 12) {
            return self::UNITS[$number];
        }

        if ($number < 20) {
            return self::UNITS[$number - 10].' belas';
        }

        if ($number < 100) {
            return trim(self::UNITS[intdiv($number, 10)].' puluh '.self::spell($number % 10));
        }

        if ($number < 200) {
            return trim('seratus '.self::spell($number - 100));
        }

        if ($number < 1000) {
            return trim(self::UNITS[intdiv($number, 100)].' ratus '.self::spell($number % 100));
        }

        if ($number < 2000) {
            return trim('seribu '.self::spell($number - 1000));
        }

        if ($number < 1_000_000) {
            return trim(self::spell(intdiv($number, 1000)).' ribu '.self::spell($number % 1000));
        }

        foreach (self::SCALES as $scale => $name) {
            if ($number >= $scale) {
                return trim(self::spell(intdiv($number, $scale)).' '.$name.' '.self::spell($number % $scale));
            }
        }

        return '';
    }
}

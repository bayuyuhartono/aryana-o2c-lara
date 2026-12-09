<?php

namespace App\Domains\Shared\Print;

use Carbon\CarbonInterface;

/**
 * Indonesian number and date formats for printed documents: 1.250.500, 09/12/2026 and
 * 9 Desember 2026 (month names are fixed here, independent of the app locale).
 */
final class PrintFormat
{
    private const array MONTHS = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    public static function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    public static function shortDate(?CarbonInterface $date): string
    {
        return $date?->format('d/m/Y') ?? '—';
    }

    public static function longDate(?CarbonInterface $date): string
    {
        return $date === null ? '—' : $date->day.' '.self::MONTHS[$date->month].' '.$date->year;
    }

    /**
     * Percentage rate without trailing zeros, e.g. "11" or "2,5".
     */
    public static function rate(?string $rate): string
    {
        return $rate === null ? '' : str_replace('.', ',', rtrim(rtrim($rate, '0'), '.'));
    }
}

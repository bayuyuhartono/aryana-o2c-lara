<?php

namespace App\Domains\Reporting\Support;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Shared\Support\Rupiah;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class ReportValueFormatter
{
    public const DASH = '—';

    /**
     * Screen and PDF text for a cell value.
     */
    public static function format(ColumnType $type, mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::DASH;
        }

        return match ($type) {
            ColumnType::Text => (string) $value,
            ColumnType::Integer => number_format((float) $value, 0, ',', '.'),
            ColumnType::Decimal => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ','),
            ColumnType::Rupiah => Rupiah::format((int) $value),
            ColumnType::Percent => number_format((float) $value, 1, ',', '.').'%',
            ColumnType::Date => self::toDate($value)->format('d/m/Y'),
        };
    }

    public static function toDate(mixed $value): CarbonInterface
    {
        return $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);
    }
}

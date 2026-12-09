<?php

namespace App\Domains\Reporting\Enums;

enum ColumnType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Rupiah = 'rupiah';
    case Percent = 'percent';
    case Date = 'date';

    /**
     * Numbers and money are right-aligned; everything else is left-aligned.
     */
    public function isNumeric(): bool
    {
        return match ($this) {
            self::Integer, self::Decimal, self::Rupiah, self::Percent => true,
            default => false,
        };
    }
}

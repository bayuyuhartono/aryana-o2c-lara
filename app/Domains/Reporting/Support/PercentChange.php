<?php

namespace App\Domains\Reporting\Support;

final class PercentChange
{
    /**
     * Percentage change from previous to current, rounded to one decimal; null when previous is zero.
     */
    public static function between(int|float $current, int|float $previous): ?float
    {
        if ($previous == 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}

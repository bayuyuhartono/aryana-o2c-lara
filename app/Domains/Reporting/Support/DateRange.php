<?php

namespace App\Domains\Reporting\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * An inclusive range of calendar dates, compared against document_date columns.
 */
final readonly class DateRange
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(CarbonImmutable $from, CarbonImmutable $to)
    {
        if ($from->startOfDay()->greaterThan($to->startOfDay())) {
            throw new InvalidArgumentException('The start date must not be after the end date.');
        }

        $this->from = $from->startOfDay();
        $this->to = $to->startOfDay();
    }

    /**
     * From the first day of the current month until today.
     */
    public static function currentMonth(): self
    {
        $today = CarbonImmutable::today();

        return new self($today->startOfMonth(), $today);
    }

    /**
     * The same period shifted back one year; 29 February becomes 28 February.
     */
    public function yearAgo(): self
    {
        return new self($this->from->subYearNoOverflow(), $this->to->subYearNoOverflow());
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function bounds(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }
}

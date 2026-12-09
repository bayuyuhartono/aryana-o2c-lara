<?php

namespace App\Domains\Reporting\Reports;

use App\Domains\Reporting\Enums\ColumnType;

/**
 * An extra block shown under the total row, e.g. "Subtotal per method": a title and label => value rows
 * whose values all share one column type.
 */
final readonly class ReportSummary
{
    /**
     * @param  array<string, int|float|string|null>  $rows
     */
    public function __construct(
        public string $title,
        public array $rows,
        public ColumnType $type = ColumnType::Rupiah,
    ) {}
}

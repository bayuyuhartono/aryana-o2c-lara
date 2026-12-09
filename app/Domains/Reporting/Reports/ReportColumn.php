<?php

namespace App\Domains\Reporting\Reports;

use App\Domains\Reporting\Enums\ColumnType;

final readonly class ReportColumn
{
    public function __construct(
        public string $key,
        public string $label,
        public ColumnType $type = ColumnType::Text,
    ) {}

    public function isNumeric(): bool
    {
        return $this->type->isNumeric();
    }
}

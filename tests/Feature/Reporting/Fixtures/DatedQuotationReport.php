<?php

namespace Tests\Feature\Reporting\Fixtures;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Reports\ReportSummary;
use App\Domains\Reporting\Support\ReportCriteria;

/**
 * Same data as QuotationListReport, but the first column is a date and there are extra summaries.
 */
class DatedQuotationReport extends QuotationListReport
{
    public function key(): string
    {
        return 'dated-quotations';
    }

    public function columns(): array
    {
        return [
            new ReportColumn('document_date', 'Date', ColumnType::Date),
            new ReportColumn('number', 'Number'),
            new ReportColumn('grand_total', 'Total', ColumnType::Rupiah),
        ];
    }

    public function summaries(ReportCriteria $criteria): array
    {
        return [
            new ReportSummary('Per status', ['Sent' => 1_250_500, 'Approved' => 750_000]),
            new ReportSummary('Counts', ['Documents' => 2], ColumnType::Integer),
        ];
    }
}

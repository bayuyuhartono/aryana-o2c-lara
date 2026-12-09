<?php

namespace Tests\Feature\Reporting\Fixtures;

use App\Domains\Quotation\Models\Quotation;
use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

/**
 * Minimal report used to test the reporting infrastructure.
 */
class QuotationListReport extends AbstractQueryReport
{
    public function key(): string
    {
        return 'quotation-list';
    }

    public function title(): string
    {
        return 'Quotation List';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Sales;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Customer, ReportFilter::Status];
    }

    public function filterOptions(ReportFilter $filter): array
    {
        return $filter === ReportFilter::Status ? ['sent' => 'Sent', 'approved' => 'Approved'] : [];
    }

    public function supportsYearOverYear(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            new ReportColumn('number', 'Number'),
            new ReportColumn('document_date', 'Date', ColumnType::Date),
            new ReportColumn('grand_total', 'Total', ColumnType::Rupiah),
            new ReportColumn('share', 'Share', ColumnType::Percent),
        ];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return Quotation::query()->toBase()
            ->select(['id', 'number', 'document_date', 'grand_total'])
            ->whereBetween('document_date', $criteria->range->bounds())
            ->when($criteria->customerId, fn (Builder $query, int $id) => $query->where('customer_id', $id))
            ->when($criteria->status, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderBy('document_date')->orderBy('id');
    }

    protected function transform(object $row): array
    {
        return [
            'number' => $row->number,
            'document_date' => $row->document_date,
            'grand_total' => (int) $row->grand_total,
            'share' => 12.5,
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        return ['grand_total' => (int) $this->query($criteria)->reorder()->sum('grand_total')];
    }
}

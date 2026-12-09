<?php

namespace App\Domains\Reporting\Reports\R6;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

class UninvoicedDeliveryNotesReport extends AbstractQueryReport
{
    public function __construct(private readonly UninvoicedDeliveryNotesQuery $source = new UninvoicedDeliveryNotesQuery) {}

    public function key(): string
    {
        return 'uninvoiced-delivery-notes';
    }

    public function title(): string
    {
        return __('Uninvoiced Delivery Notes');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::DeliveryBilling;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Customer];
    }

    public function columns(): array
    {
        return [
            new ReportColumn('note_number', __('Delivery note number')),
            new ReportColumn('note_date', __('Date'), ColumnType::Date),
            new ReportColumn('po_number', __('PO number')),
            new ReportColumn('customer', __('Customer')),
            new ReportColumn('total_quantity', __('Total quantity'), ColumnType::Integer),
            new ReportColumn('age_days', __('Age (days)'), ColumnType::Integer),
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        return ['total_quantity' => $this->source->totals($criteria->range, $criteria->customerId)['quantity']];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return $this->source->query($criteria->range, $criteria->customerId);
    }

    protected function transform(object $row): array
    {
        return $this->source->present($row);
    }
}

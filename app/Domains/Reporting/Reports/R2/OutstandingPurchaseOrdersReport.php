<?php

namespace App\Domains\Reporting\Reports\R2;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

class OutstandingPurchaseOrdersReport extends AbstractQueryReport
{
    public function __construct(private readonly OutstandingPurchaseOrdersQuery $source = new OutstandingPurchaseOrdersQuery) {}

    public function key(): string
    {
        return 'outstanding-po';
    }

    public function title(): string
    {
        return __('Outstanding Purchase Orders');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::DeliveryBilling;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Customer, ReportFilter::Product];
    }

    public function columns(): array
    {
        return [
            new ReportColumn('po_number', __('PO number')),
            new ReportColumn('customer', __('Customer')),
            new ReportColumn('product_code', __('Product code')),
            new ReportColumn('product_name', __('Product')),
            new ReportColumn('ordered', __('Ordered'), ColumnType::Integer),
            new ReportColumn('delivered', __('Delivered'), ColumnType::Integer),
            new ReportColumn('remaining', __('Remaining'), ColumnType::Integer),
            new ReportColumn('po_date', __('PO date'), ColumnType::Date),
            new ReportColumn('age_days', __('Age (days)'), ColumnType::Integer),
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        $totals = $this->source->totals($criteria->range, $criteria->customerId, $criteria->productId);

        return ['ordered' => $totals['ordered'], 'delivered' => $totals['delivered'], 'remaining' => $totals['remaining']];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return $this->source->query($criteria->range, $criteria->customerId, $criteria->productId);
    }

    protected function transform(object $row): array
    {
        return $this->source->present($row);
    }
}

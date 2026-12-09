<?php

namespace App\Domains\Reporting\Reports\R4;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

/**
 * R4: margin per issued or closed purchase order. Sales value is the tax-exclusive amount
 * (subtotal − discount), cost is the material cost total (HPP), margin % is margin ÷ sales value.
 */
class PoMarginReport extends AbstractQueryReport
{
    public function key(): string
    {
        return 'po-margin';
    }

    public function title(): string
    {
        return __('Margin per purchase order');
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
        return $filter === ReportFilter::Status
            ? [PurchaseOrderStatus::Issued->value => __('Issued'), PurchaseOrderStatus::Closed->value => __('Closed')]
            : [];
    }

    public function supportsYearOverYear(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            new ReportColumn('number', __('PO number')),
            new ReportColumn('document_date', __('PO date'), ColumnType::Date),
            new ReportColumn('customer', __('Customer')),
            new ReportColumn('sales_value', __('Sales value'), ColumnType::Rupiah),
            new ReportColumn('cost', __('Cost (HPP)'), ColumnType::Rupiah),
            new ReportColumn('margin', __('Margin'), ColumnType::Rupiah),
            new ReportColumn('margin_percent', __('Margin %'), ColumnType::Percent),
        ];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return $this->base($criteria)
            ->leftJoin('customers', 'customers.id', '=', 'purchase_orders.customer_id')
            ->selectRaw('purchase_orders.number, purchase_orders.document_date, customers.company_name as customer, CAST(purchase_orders.subtotal AS SIGNED) - CAST(purchase_orders.discount_amount AS SIGNED) as sales_value, purchase_orders.material_cost_total as cost')
            ->orderBy('purchase_orders.document_date')->orderBy('purchase_orders.id');
    }

    protected function transform(object $row): array
    {
        return $this->withMargin([
            'number' => $row->number,
            'document_date' => $row->document_date,
            'customer' => $row->customer,
            'sales_value' => (int) $row->sales_value,
            'cost' => (int) $row->cost,
        ]);
    }

    public function totals(ReportCriteria $criteria): array
    {
        $row = $this->base($criteria)
            ->selectRaw('COALESCE(SUM(CAST(purchase_orders.subtotal AS SIGNED) - CAST(purchase_orders.discount_amount AS SIGNED)), 0) as sales_value, COALESCE(SUM(purchase_orders.material_cost_total), 0) as cost')
            ->first();

        return $this->withMargin(['sales_value' => (int) $row->sales_value, 'cost' => (int) $row->cost]);
    }

    /**
     * Margin and margin % (a dash when sales value is zero).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function withMargin(array $values): array
    {
        $values['margin'] = $values['sales_value'] - $values['cost'];
        $values['margin_percent'] = $values['sales_value'] === 0 ? null : $values['margin'] / $values['sales_value'] * 100;

        return $values;
    }

    private function base(ReportCriteria $criteria): Builder
    {
        $table = (new PurchaseOrder)->getTable();
        $statuses = $criteria->status !== null
            ? [$criteria->status]
            : [PurchaseOrderStatus::Issued->value, PurchaseOrderStatus::Closed->value];

        return PurchaseOrder::query()->toBase()
            ->whereIn("{$table}.status", $statuses)
            ->whereBetween("{$table}.document_date", $criteria->range->bounds())
            ->when($criteria->customerId, fn (Builder $query, int $id) => $query->where("{$table}.customer_id", $id));
    }
}

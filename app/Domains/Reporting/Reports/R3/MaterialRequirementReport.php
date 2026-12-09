<?php

namespace App\Domains\Reporting\Reports\R3;

use App\Domains\Material\Models\Material;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItemMaterial;
use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;

/**
 * R3: material needs from the BOM snapshot of issued purchase order items. Total need uses the ordered
 * quantity, remaining need uses what is not delivered yet, and the remaining cost is priced at the
 * material's current latest_price, rounded half up to whole rupiah per row.
 */
class MaterialRequirementReport extends AbstractQueryReport
{
    public function key(): string
    {
        return 'material-requirement';
    }

    public function title(): string
    {
        return __('Material requirement');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::ProductionMaterial;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Customer, ReportFilter::Product];
    }

    public function columns(): array
    {
        return [
            new ReportColumn('material', __('Material')),
            new ReportColumn('unit', __('Unit')),
            new ReportColumn('total_need', __('Total need'), ColumnType::Decimal),
            new ReportColumn('remaining_need', __('Remaining need'), ColumnType::Decimal),
            new ReportColumn('latest_price', __('Current price'), ColumnType::Rupiah),
            new ReportColumn('estimated_cost', __('Estimated remaining cost'), ColumnType::Rupiah),
        ];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        $bomTable = (new PurchaseOrderItemMaterial)->getTable();
        $itemTable = (new PurchaseOrderItem)->getTable();
        $orderTable = (new PurchaseOrder)->getTable();
        $materialTable = (new Material)->getTable();

        return PurchaseOrderItemMaterial::query()->toBase()
            ->join($itemTable, "{$itemTable}.id", '=', "{$bomTable}.purchase_order_item_id")
            ->join($orderTable, "{$orderTable}.id", '=', "{$itemTable}.purchase_order_id")
            ->join($materialTable, "{$materialTable}.id", '=', "{$bomTable}.material_id")
            ->where("{$orderTable}.status", PurchaseOrderStatus::Issued->value)
            ->whereBetween("{$orderTable}.document_date", $criteria->range->bounds())
            ->when($criteria->customerId, fn (Builder $query, int $id) => $query->where("{$orderTable}.customer_id", $id))
            ->when($criteria->productId, fn (Builder $query, int $id) => $query->where("{$itemTable}.product_id", $id))
            ->groupBy("{$materialTable}.id", "{$materialTable}.code", "{$materialTable}.name", "{$materialTable}.unit", "{$materialTable}.latest_price")
            ->orderBy("{$materialTable}.name")->orderBy("{$materialTable}.id")
            ->selectRaw(
                "CONCAT({$materialTable}.code, ' – ', {$materialTable}.name) as material, {$materialTable}.unit as unit, {$materialTable}.latest_price as latest_price,
                SUM({$bomTable}.quantity_per_unit * {$itemTable}.quantity) as total_need,
                SUM({$bomTable}.quantity_per_unit * GREATEST({$itemTable}.quantity - {$itemTable}.delivered_quantity, 0)) as remaining_need"
            );
    }

    protected function transform(object $row): array
    {
        return [
            'material' => $row->material,
            'unit' => $row->unit,
            'total_need' => (string) $row->total_need,
            'remaining_need' => (string) $row->remaining_need,
            'latest_price' => (int) $row->latest_price,
            'estimated_cost' => $this->cost((string) $row->remaining_need, (int) $row->latest_price),
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        $total = 0;

        foreach ($this->query($criteria)->cursor() as $row) {
            $total += $this->cost((string) $row->remaining_need, (int) $row->latest_price);
        }

        return ['estimated_cost' => $total];
    }

    /**
     * Remaining need × current price, rounded half up to whole rupiah.
     */
    private function cost(string $remainingNeed, int $price): int
    {
        return BigDecimal::of($remainingNeed)->multipliedBy($price)->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}

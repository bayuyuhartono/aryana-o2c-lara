<?php

namespace App\Domains\Reporting\Reports\R5;

use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\MaterialPriceHistory;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

/**
 * R5: material price history by change date, with old and new price, the difference, where the change
 * came from (manual, initial or a purchase order and its number) and who made it.
 */
class MaterialPriceHistoryReport extends AbstractQueryReport
{
    public function key(): string
    {
        return 'material-price-history';
    }

    public function title(): string
    {
        return __('Material price history');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::ProductionMaterial;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Material];
    }

    public function columns(): array
    {
        return [
            new ReportColumn('changed_at', __('Change date'), ColumnType::Date),
            new ReportColumn('material', __('Material')),
            new ReportColumn('old_price', __('Old price'), ColumnType::Rupiah),
            new ReportColumn('new_price', __('New price'), ColumnType::Rupiah),
            new ReportColumn('difference', __('Difference'), ColumnType::Rupiah),
            new ReportColumn('source', __('Source')),
            new ReportColumn('changed_by', __('Changed by')),
        ];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        $table = (new MaterialPriceHistory)->getTable();

        return MaterialPriceHistory::query()->toBase()
            ->join('materials', 'materials.id', '=', "{$table}.material_id")
            ->leftJoin('users', 'users.id', '=', "{$table}.changed_by")
            ->leftJoin('purchase_orders', function ($join) use ($table): void {
                $join->on('purchase_orders.id', '=', "{$table}.source_id")
                    ->where("{$table}.source_type", '=', (new PurchaseOrder)->getMorphClass());
            })
            ->whereBetween("{$table}.changed_at", [
                $criteria->range->from->startOfDay()->toDateTimeString(),
                $criteria->range->to->endOfDay()->toDateTimeString(),
            ])
            ->when($criteria->materialId, fn (Builder $query, int $id) => $query->where("{$table}.material_id", $id))
            ->orderBy("{$table}.changed_at")->orderBy("{$table}.id")
            ->selectRaw("{$table}.changed_at, CONCAT(materials.code, ' – ', materials.name) as material, {$table}.old_price, {$table}.new_price, {$table}.source, purchase_orders.number as order_number, users.name as changed_by");
    }

    protected function transform(object $row): array
    {
        $source = PriceChangeSource::from($row->source)->label();

        return [
            'changed_at' => $row->changed_at,
            'material' => $row->material,
            'old_price' => $row->old_price === null ? null : (int) $row->old_price,
            'new_price' => (int) $row->new_price,
            'difference' => $row->old_price === null ? null : (int) $row->new_price - (int) $row->old_price,
            'source' => $row->order_number !== null ? $source.' '.$row->order_number : $source,
            'changed_by' => $row->changed_by,
        ];
    }
}

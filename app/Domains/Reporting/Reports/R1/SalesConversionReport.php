<?php

namespace App\Domains\Reporting\Reports\R1;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Models\QuotationItem;
use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * R1: quotations sent and converted, win rates and issued purchase order value, grouped by customer,
 * product or month. Quotation value is grand_total (product groups use item line subtotals).
 * Month groups follow each document's own document_date.
 */
class SalesConversionReport extends AbstractQueryReport
{
    private const SENT_STATUSES = [
        QuotationStatus::Sent, QuotationStatus::Approved, QuotationStatus::Converted,
        QuotationStatus::Rejected, QuotationStatus::Expired,
    ];

    public function key(): string
    {
        return 'sales-conversion';
    }

    public function title(): string
    {
        return __('Sales summary & conversion');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Sales;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::GroupBy];
    }

    public function filterOptions(ReportFilter $filter): array
    {
        return $filter === ReportFilter::GroupBy
            ? ['customer' => __('Customer'), 'product' => __('Product'), 'month' => __('Month')]
            : [];
    }

    public function supportsYearOverYear(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            new ReportColumn('label', __('Group')),
            new ReportColumn('sent_count', __('Quotations sent'), ColumnType::Integer),
            new ReportColumn('sent_value', __('Sent value'), ColumnType::Rupiah),
            new ReportColumn('converted_count', __('Quotations converted'), ColumnType::Integer),
            new ReportColumn('converted_value', __('Converted value'), ColumnType::Rupiah),
            new ReportColumn('win_rate_count', __('Win rate (count)'), ColumnType::Percent),
            new ReportColumn('win_rate_value', __('Win rate (value)'), ColumnType::Percent),
            new ReportColumn('po_value', __('Issued PO value'), ColumnType::Rupiah),
        ];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        $union = $this->union($criteria);
        $dimension = $criteria->groupBy ?? 'customer';

        $query = DB::query()->fromSub($union, 'r')
            ->selectRaw('r.gid, '.$this->aggregates());

        return match ($dimension) {
            'product' => $query
                ->leftJoin('products', 'products.id', '=', 'r.gid')
                ->addSelect(DB::raw("MAX(CONCAT(products.code, ' – ', products.name)) as label"))
                ->groupBy('r.gid')->orderBy('label')->orderBy('r.gid'),
            'month' => $query
                ->addSelect(DB::raw('r.gid as label'))
                ->groupBy('r.gid')->orderBy('r.gid'),
            default => $query
                ->leftJoin('customers', 'customers.id', '=', 'r.gid')
                ->addSelect(DB::raw('MAX(customers.company_name) as label'))
                ->groupBy('r.gid')->orderBy('label')->orderBy('r.gid'),
        };
    }

    protected function transform(object $row): array
    {
        return $this->derive([
            'label' => $row->label ?? '—',
            'sent_count' => (int) $row->sent_count,
            'sent_value' => (int) $row->sent_value,
            'converted_count' => (int) $row->converted_count,
            'converted_value' => (int) $row->converted_value,
            'po_value' => (int) $row->po_value,
        ]);
    }

    public function totals(ReportCriteria $criteria): array
    {
        $row = DB::query()->fromSub($this->union($criteria), 'r')->selectRaw($this->aggregates())->first();

        return $this->derive([
            'sent_count' => (int) $row->sent_count,
            'sent_value' => (int) $row->sent_value,
            'converted_count' => (int) $row->converted_count,
            'converted_value' => (int) $row->converted_value,
            'po_value' => (int) $row->po_value,
        ]);
    }

    /**
     * Adds the win rates (Converted ÷ sent); null when nothing was sent.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function derive(array $values): array
    {
        $values['win_rate_count'] = $values['sent_count'] > 0 ? $values['converted_count'] / $values['sent_count'] * 100 : null;
        $values['win_rate_value'] = $values['sent_value'] > 0 ? $values['converted_value'] / $values['sent_value'] * 100 : null;

        return $values;
    }

    private function aggregates(): string
    {
        return 'COALESCE(SUM(r.sent_count), 0) as sent_count, COALESCE(SUM(r.sent_value), 0) as sent_value, '
            .'COALESCE(SUM(r.converted_count), 0) as converted_count, COALESCE(SUM(r.converted_value), 0) as converted_value, '
            .'COALESCE(SUM(r.po_value), 0) as po_value';
    }

    /**
     * One row per quotation (or quotation product) and per purchase order (or purchase order item), all keyed by group.
     */
    private function union(ReportCriteria $criteria): Builder
    {
        $bounds = $criteria->range->bounds();
        $sent = array_map(fn (QuotationStatus $status): string => $status->value, self::SENT_STATUSES);
        $converted = QuotationStatus::Converted->value;
        $issued = [PurchaseOrderStatus::Issued->value, PurchaseOrderStatus::Closed->value];
        $dimension = $criteria->groupBy ?? 'customer';

        $quotationTable = (new Quotation)->getTable();
        $orderTable = (new PurchaseOrder)->getTable();

        if ($dimension === 'product') {
            $quotationItems = (new QuotationItem)->getTable();
            $orderItems = (new PurchaseOrderItem)->getTable();

            $quotations = DB::query()->fromSub(
                DB::table($quotationItems)
                    ->join($quotationTable, "{$quotationTable}.id", '=', "{$quotationItems}.quotation_id")
                    ->whereBetween("{$quotationTable}.document_date", $bounds)
                    ->whereIn("{$quotationTable}.status", $sent)
                    ->groupBy("{$quotationItems}.quotation_id", "{$quotationItems}.product_id", "{$quotationTable}.status")
                    ->selectRaw("{$quotationItems}.product_id as gid, SUM({$quotationItems}.line_subtotal) as value, {$quotationTable}.status as status"),
                'q',
            )->selectRaw('gid, 1 as sent_count, value as sent_value, (status = ?) as converted_count, CASE WHEN status = ? THEN value ELSE 0 END as converted_value, 0 as po_value', [$converted, $converted]);

            $orders = DB::table($orderItems)
                ->join($orderTable, "{$orderTable}.id", '=', "{$orderItems}.purchase_order_id")
                ->whereBetween("{$orderTable}.document_date", $bounds)
                ->whereIn("{$orderTable}.status", $issued)
                ->groupBy("{$orderItems}.product_id")
                ->selectRaw("{$orderItems}.product_id as gid, 0, 0, 0, 0, SUM({$orderItems}.line_subtotal)");

            return $quotations->unionAll($orders);
        }

        $key = $dimension === 'month' ? "DATE_FORMAT({$quotationTable}.document_date, '%Y-%m')" : "{$quotationTable}.customer_id";
        $orderKey = $dimension === 'month' ? "DATE_FORMAT({$orderTable}.document_date, '%Y-%m')" : "{$orderTable}.customer_id";

        $quotations = DB::table($quotationTable)
            ->whereBetween('document_date', $bounds)
            ->whereIn('status', $sent)
            ->selectRaw("{$key} as gid, 1 as sent_count, grand_total as sent_value, (status = ?) as converted_count, CASE WHEN status = ? THEN grand_total ELSE 0 END as converted_value, 0 as po_value", [$converted, $converted]);

        $orders = DB::table($orderTable)
            ->whereBetween('document_date', $bounds)
            ->whereIn('status', $issued)
            ->selectRaw("{$orderKey} as gid, 0, 0, 0, 0, grand_total");

        return $quotations->unionAll($orders);
    }
}

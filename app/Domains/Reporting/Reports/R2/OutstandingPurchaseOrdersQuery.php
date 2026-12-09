<?php

namespace App\Domains\Reporting\Reports\R2;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * R2: outstanding purchase orders. One row per line of an ISSUED order that still has quantity to
 * deliver (ordered - delivered > 0). A snapshot of now; the period only filters the order date.
 * Everything is aggregated in the database; the query only reads other domains' models.
 */
final class OutstandingPurchaseOrdersQuery
{
    /**
     * @return QueryBuilder rows with: item_id, po_number, po_revision, po_date, customer_name, product_code, product_name, ordered, delivered, remaining
     */
    public function query(?DateRange $period = null, ?int $customerId = null, ?int $productId = null): QueryBuilder
    {
        return $this->base($period, $customerId, $productId)
            ->select([
                'purchase_order_items.id as item_id',
                'po.number as po_number',
                'po.revision as po_revision',
                'po.document_date as po_date',
                'c.company_name as customer_name',
                'purchase_order_items.product_code',
                'purchase_order_items.product_name',
                'purchase_order_items.quantity as ordered',
                'purchase_order_items.delivered_quantity as delivered',
            ])
            ->selectRaw('purchase_order_items.quantity - purchase_order_items.delivered_quantity as remaining')
            ->orderBy('po.document_date')
            ->orderBy('po.id')
            ->orderBy('purchase_order_items.position')
            ->toBase();
    }

    /**
     * @return array{lines: int, ordered: int, delivered: int, remaining: int}
     */
    public function totals(?DateRange $period = null, ?int $customerId = null, ?int $productId = null): array
    {
        $totals = $this->base($period, $customerId, $productId)
            ->selectRaw('COUNT(*) as line_count, SUM(purchase_order_items.quantity) as ordered, SUM(purchase_order_items.delivered_quantity) as delivered')
            ->toBase()
            ->first();

        return [
            'lines' => (int) $totals->line_count,
            'ordered' => (int) $totals->ordered,
            'delivered' => (int) $totals->delivered,
            'remaining' => (int) $totals->ordered - (int) $totals->delivered,
        ];
    }

    /**
     * A row as shown and exported: the displayed order number and the age in days since the order date.
     *
     * @return array{po_number: string, customer: string, product_code: string, product_name: string, ordered: int, delivered: int, remaining: int, po_date: string, age_days: int}
     */
    public function present(object $record, ?CarbonImmutable $today = null): array
    {
        $date = CarbonImmutable::parse($record->po_date)->startOfDay();

        return [
            'po_number' => $record->po_revision > 0 ? "{$record->po_number}-REV{$record->po_revision}" : (string) $record->po_number,
            'customer' => $record->customer_name,
            'product_code' => $record->product_code,
            'product_name' => $record->product_name,
            'ordered' => (int) $record->ordered,
            'delivered' => (int) $record->delivered,
            'remaining' => (int) $record->remaining,
            'po_date' => $date->toDateString(),
            'age_days' => (int) $date->diffInDays($today ?? CarbonImmutable::today(), true),
        ];
    }

    /**
     * @return Builder<PurchaseOrderItem>
     */
    private function base(?DateRange $period, ?int $customerId, ?int $productId): Builder
    {
        return PurchaseOrderItem::query()
            ->join('purchase_orders as po', 'po.id', '=', 'purchase_order_items.purchase_order_id')
            ->join('customers as c', 'c.id', '=', 'po.customer_id')
            ->where('po.status', PurchaseOrderStatus::Issued->value)
            ->whereColumn('purchase_order_items.quantity', '>', 'purchase_order_items.delivered_quantity')
            ->when($period !== null, fn (Builder $query) => $query->whereBetween('po.document_date', $period->bounds()))
            ->when($customerId !== null, fn (Builder $query) => $query->where('po.customer_id', $customerId))
            ->when($productId !== null, fn (Builder $query) => $query->where('purchase_order_items.product_id', $productId));
    }
}

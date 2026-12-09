<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Invoice\Models\InvoiceItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;

/**
 * The invoiced quantity per order line: the sum over lines of ACTIVE invoices. Call it inside the
 * purchase order lock.
 */
class CalculateInvoicedQuantities
{
    /**
     * Subtotal and discount already given on the order's active invoices.
     *
     * @return array{subtotal: int, discount: int}
     */
    public function totals(PurchaseOrder $purchaseOrder): array
    {
        $active = Invoice::query()->where('purchase_order_id', $purchaseOrder->id)->whereIn('status', InvoiceDocumentStatus::active());

        return ['subtotal' => (int) (clone $active)->sum('subtotal'), 'discount' => (int) (clone $active)->sum('discount_amount')];
    }

    /**
     * @return array<int, int> purchase order item id => invoiced quantity, zeros included
     */
    public function handle(PurchaseOrder $purchaseOrder): array
    {
        $sums = InvoiceItem::query()
            ->selectRaw('purchase_order_item_id, SUM(quantity) as total')
            ->whereIn('purchase_order_item_id', $purchaseOrder->items()->select('id'))
            ->whereHas('invoice', fn ($query) => $query->whereIn('status', InvoiceDocumentStatus::active()))
            ->groupBy('purchase_order_item_id')
            ->pluck('total', 'purchase_order_item_id');

        return $purchaseOrder->items()->pluck('id')
            ->mapWithKeys(fn (int $id): array => [$id => (int) ($sums[$id] ?? 0)])
            ->all();
    }
}

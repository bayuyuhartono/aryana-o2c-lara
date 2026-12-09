<?php

namespace App\Domains\PurchaseOrder\Listeners;

use App\Domains\Invoice\Events\InvoicedQuantitiesChanged;
use App\Domains\PurchaseOrder\Actions\ResolvePurchaseOrderClosure;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;

/**
 * Writes the absolute invoiced totals to the order lines, and the invoiced subtotal and discount to the order. Idempotent; runs inside the invoice
 * transaction, which already holds the PO lock.
 */
class RefreshPurchaseOrderInvoiced
{
    public function __construct(private ResolvePurchaseOrderClosure $resolveClosure) {}

    public function handle(InvoicedQuantitiesChanged $event): void
    {
        PurchaseOrder::query()->whereKey($event->purchaseOrderId)->update([
            'invoiced_subtotal' => $event->invoicedSubtotal,
            'invoiced_discount' => $event->invoicedDiscount,
        ]);

        foreach ($event->invoicedByItem as $itemId => $quantity) {
            PurchaseOrderItem::query()
                ->whereKey($itemId)
                ->where('purchase_order_id', $event->purchaseOrderId)
                ->where('invoiced_quantity', '!=', $quantity)
                ->update(['invoiced_quantity' => $quantity]);
        }

        $this->resolveClosure->handle(PurchaseOrder::query()->findOrFail($event->purchaseOrderId));
    }
}

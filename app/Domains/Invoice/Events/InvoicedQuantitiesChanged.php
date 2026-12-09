<?php

namespace App\Domains\Invoice\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Total invoiced quantity per purchase order line, over the order's active invoices.
 *
 * Like DeliveredQuantitiesChanged this is deliberately NOT ShouldDispatchAfterCommit: it is
 * dispatched inside the issue/void transaction while the purchase order row is locked, carries
 * ABSOLUTE totals, and its synchronous listener in the PurchaseOrder domain writes them under that
 * lock. A failing listener rolls the invoice change back.
 */
class InvoicedQuantitiesChanged
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $invoicedByItem  purchase order item id => invoiced quantity, zeros included
     * @param  int  $invoicedSubtotal  total subtotal of the order's active invoices
     * @param  int  $invoicedDiscount  total discount given on the order's active invoices
     */
    public function __construct(
        public int $purchaseOrderId,
        public array $invoicedByItem,
        public int $invoicedSubtotal,
        public int $invoicedDiscount,
    ) {}
}

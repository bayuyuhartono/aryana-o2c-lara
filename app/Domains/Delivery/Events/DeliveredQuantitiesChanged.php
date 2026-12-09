<?php

namespace App\Domains\Delivery\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Total delivered quantity per purchase order line after an issue or void of a delivery note.
 *
 * Deliberately NOT ShouldDispatchAfterCommit (an exception to the usual pattern): it is dispatched
 * inside the issue/void transaction while the purchase order row is locked, and the synchronous
 * listener in the PurchaseOrder domain writes the ABSOLUTE totals under that same lock. That makes
 * the write impossible to reorder against a PO revision (which locks the same row), and a failing
 * listener rolls the whole delivery note change back.
 */
class DeliveredQuantitiesChanged
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $deliveredByItem  purchase order item id => total delivered quantity, zeros included
     */
    public function __construct(public int $purchaseOrderId, public array $deliveredByItem) {}
}

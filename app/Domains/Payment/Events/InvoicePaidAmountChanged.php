<?php

namespace App\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Total of the VERIFIED payments of an invoice after a verification or a void.
 *
 * Like the delivery and invoice events this is deliberately NOT ShouldDispatchAfterCommit: it is
 * dispatched inside the payment transaction while the purchase order and invoice rows are locked,
 * carries an ABSOLUTE total, and its synchronous listener in the Invoice domain writes paid_amount
 * and the status under those locks. A failing listener rolls the payment change back.
 */
class InvoicePaidAmountChanged
{
    use Dispatchable;

    public function __construct(public int $invoiceId, public int $verifiedTotal) {}
}

<?php

namespace App\Domains\Invoice\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Number of the order's invoices that still wait for payment (Issued or PartiallyPaid), absolute.
 * Same in-transaction, under-lock pattern as InvoicedQuantitiesChanged (not after commit on purpose).
 */
class OpenInvoiceCountChanged
{
    use Dispatchable;

    public function __construct(public int $purchaseOrderId, public int $openInvoiceCount) {}
}

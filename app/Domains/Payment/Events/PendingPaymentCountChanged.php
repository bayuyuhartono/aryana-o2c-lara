<?php

namespace App\Domains\Payment\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Number of PENDING payments of an invoice after a payment was recorded, edited, deleted, verified
 * or rejected. Same in-transaction, under-lock, absolute-value pattern as InvoicePaidAmountChanged
 * (deliberately not after commit): the Invoice domain keeps it in invoices.pending_payment_count so
 * an invoice with payments waiting for verification cannot be voided.
 */
class PendingPaymentCountChanged
{
    use Dispatchable;

    public function __construct(public int $invoiceId, public int $pendingCount) {}
}

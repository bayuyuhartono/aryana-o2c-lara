<?php

namespace App\Domains\Invoice\Listeners;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Events\PendingPaymentCountChanged;

/**
 * Writes pending_payment_count. Idempotent; runs inside the payment transaction, which holds the
 * invoice lock.
 */
class RefreshInvoicePendingPaymentCount
{
    public function handle(PendingPaymentCountChanged $event): void
    {
        Invoice::query()
            ->whereKey($event->invoiceId)
            ->where('pending_payment_count', '!=', $event->pendingCount)
            ->update(['pending_payment_count' => $event->pendingCount]);
    }
}

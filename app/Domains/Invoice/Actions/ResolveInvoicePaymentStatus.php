<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;

/**
 * The one place that turns "how much was paid" into an invoice status. Settled is checked first, so an
 * invoice with nothing to pay (amount due 0, e.g. a 100% discount) is Closed without any payment.
 * Used when an invoice is issued and when verified payments change.
 */
class ResolveInvoicePaymentStatus
{
    public function handle(int $paidAmount, int $amountDue): InvoiceDocumentStatus
    {
        return match (true) {
            $paidAmount >= $amountDue => InvoiceDocumentStatus::Closed,
            $paidAmount > 0 => InvoiceDocumentStatus::PartiallyPaid,
            default => InvoiceDocumentStatus::Issued,
        };
    }
}

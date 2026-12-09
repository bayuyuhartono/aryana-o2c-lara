<?php

namespace App\Domains\Invoice\Listeners;

use App\Domains\Invoice\Actions\CountOpenInvoices;
use App\Domains\Invoice\Actions\ResolveInvoicePaymentStatus;
use App\Domains\Invoice\Events\OpenInvoiceCountChanged;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Events\InvoicePaidAmountChanged;
use App\Domains\Shared\Support\AuditLog;

/**
 * Writes paid_amount and the status that follows from it: nothing paid is Issued, partly paid is
 * PartiallyPaid, fully paid is Closed. This also reopens a Closed invoice when a payment is voided.
 * Idempotent; runs inside the payment transaction, which holds the PO and invoice locks.
 */
class RefreshInvoicePaidAmount
{
    public function __construct(
        private CountOpenInvoices $countOpenInvoices,
        private ResolveInvoicePaymentStatus $resolveStatus,
    ) {}

    public function handle(InvoicePaidAmountChanged $event): void
    {
        $invoice = Invoice::query()->findOrFail($event->invoiceId);

        if (! $invoice->status->isActive()) {
            return;
        }

        $previous = $invoice->status;
        $status = $this->resolveStatus->handle($event->verifiedTotal, $invoice->amount_due);

        $invoice->forceFill(['paid_amount' => $event->verifiedTotal, 'status' => $status])->saveQuietly();

        if ($status !== $previous) {
            activity(AuditLog::NAME)
                ->performedOn($invoice)
                ->event($status->value)
                ->withChanges(['old' => ['status' => $previous->value], 'attributes' => ['status' => $status->value, 'paid_amount' => $event->verifiedTotal]])
                ->log("Invoice {$invoice->number} {$status->value}");
        }

        OpenInvoiceCountChanged::dispatch($invoice->purchase_order_id, $this->countOpenInvoices->handle($invoice->purchase_order_id));
    }
}

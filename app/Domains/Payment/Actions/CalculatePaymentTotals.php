<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;

/**
 * Sums of an invoice's payments. Call it inside the invoice lock.
 */
class CalculatePaymentTotals
{
    public function verified(Invoice $invoice): int
    {
        return (int) Payment::query()->where('invoice_id', $invoice->id)->where('status', PaymentStatus::Verified)->sum('amount');
    }

    public function pending(Invoice $invoice, ?int $exceptPaymentId = null): int
    {
        return (int) Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Pending)
            ->when($exceptPaymentId !== null, fn ($query) => $query->whereKeyNot($exceptPaymentId))
            ->sum('amount');
    }

    public function pendingCount(Invoice $invoice): int
    {
        return Payment::query()->where('invoice_id', $invoice->id)->where('status', PaymentStatus::Pending)->count();
    }

    /**
     * What may still be recorded: amount due minus verified payments minus the other pending ones,
     * so two pending records can never add up to more than the invoice.
     */
    public function recordable(Invoice $invoice, ?int $exceptPaymentId = null): int
    {
        return max(0, $invoice->amount_due - $this->verified($invoice) - $this->pending($invoice, $exceptPaymentId));
    }
}

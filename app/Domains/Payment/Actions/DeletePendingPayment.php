<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Events\PendingPaymentCountChanged;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class DeletePendingPayment
{
    public function __construct(private CalculatePaymentTotals $totals) {}

    /**
     * A pending payment has no receipt number yet, so it can be removed, whatever the invoice's
     * status is (old data can always be cleaned up).
     *
     * @throws InvalidStatusTransition when the payment is no longer pending.
     */
    public function handle(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($locked->status !== PaymentStatus::Pending) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $locked->delete();
            PendingPaymentCountChanged::dispatch($invoice->id, $this->totals->pendingCount($invoice));
        });
    }
}

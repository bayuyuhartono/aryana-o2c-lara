<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Events\PendingPaymentCountChanged;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class UpdatePendingPayment
{
    public function __construct(
        private SavePendingPayment $savePayment,
        private CalculatePaymentTotals $totals,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidStatusTransition when the payment is no longer pending.
     */
    public function handle(Payment $payment, array $data): Payment
    {
        return DB::transaction(function () use ($payment, $data): Payment {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($locked->status !== PaymentStatus::Pending) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $saved = $this->savePayment->handle($locked, $invoice, $data);
            PendingPaymentCountChanged::dispatch($invoice->id, $this->totals->pendingCount($invoice));

            return $saved;
        });
    }
}

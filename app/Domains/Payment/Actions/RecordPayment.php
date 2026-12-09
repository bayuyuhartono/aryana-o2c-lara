<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Events\PendingPaymentCountChanged;
use App\Domains\Payment\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPayment
{
    public function __construct(
        private SavePendingPayment $savePayment,
        private CalculatePaymentTotals $totals,
    ) {}

    /**
     * @param  array<string, mixed>  $data  payment_date, amount, method, reference, notes.
     *
     * @throws ValidationException when the invoice cannot take payments or the amount is too high.
     */
    public function handle(Invoice $invoice, array $data, User $actor): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $actor): Payment {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->getKey());

            $payment = new Payment;
            $payment->forceFill([
                'invoice_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'status' => PaymentStatus::Pending,
                'created_by' => $actor->id,
            ]);

            $saved = $this->savePayment->handle($payment, $locked, $data);
            PendingPaymentCountChanged::dispatch($locked->id, $this->totals->pendingCount($locked));

            return $saved;
        });
    }
}

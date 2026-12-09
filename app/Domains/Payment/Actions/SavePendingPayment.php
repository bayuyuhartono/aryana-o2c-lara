<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Support\Rupiah;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Shared by record and edit. Overpayment is refused (decision #5); the check here counts the other
 * pending payments too, and the binding one happens at verification. Call it in a transaction with
 * the invoice row locked.
 */
class SavePendingPayment
{
    public function __construct(private CalculatePaymentTotals $totals) {}

    /**
     * @param  array<string, mixed>  $data  payment_date, amount, method, reference, notes.
     *
     * @throws ValidationException
     */
    public function handle(Payment $payment, Invoice $invoice, array $data): Payment
    {
        $errors = [];
        $amount = (int) $data['amount'];

        if (! in_array($invoice->status, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid], true)) {
            $errors['invoice'] = __('Payments can only be recorded for an issued or partially paid invoice.');
        }

        if ($amount < 1) {
            $errors['amount'] = __('The amount must be at least 1.');
        } elseif ($amount > ($recordable = $this->totals->recordable($invoice, $payment->exists ? $payment->getKey() : null))) {
            $errors['amount'] = __('The amount exceeds what can still be recorded (:remaining).', ['remaining' => Rupiah::format($recordable)]);
        }

        if (PaymentMethod::tryFrom((string) ($data['method'] instanceof PaymentMethod ? $data['method']->value : $data['method'])) === null) {
            $errors['method'] = __('Choose a payment method.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $payment->fill(Arr::only($data, $payment->getFillable()))->save();

        return $payment;
    }
}

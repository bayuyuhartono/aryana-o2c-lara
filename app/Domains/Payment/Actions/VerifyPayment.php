<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\Rupiah;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VerifyPayment
{
    public function __construct(
        private TransitionPayment $transition,
        private GenerateDocumentNumber $generateNumber,
    ) {}

    /**
     * The amount is checked against what is still unpaid inside the locks; this is the check that
     * decides. The receipt number (KW) is taken last, with the payment date, and a failure uses none.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException when the invoice cannot take payments or the amount exceeds what is unpaid.
     */
    public function handle(Payment $payment, User $actor): Payment
    {
        return $this->transition->handle($payment, PaymentStatus::Verified, function (Payment $locked, Invoice $invoice, int $verified) use ($actor): void {
            if (! in_array($invoice->status, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid], true)) {
                throw ValidationException::withMessages(['invoice' => __('Payments can only be verified for an issued or partially paid invoice.')]);
            }

            $unpaid = max(0, $invoice->amount_due - $verified);

            if ($locked->amount > $unpaid) {
                throw ValidationException::withMessages([
                    'amount' => __('The amount exceeds what is still unpaid (:remaining).', ['remaining' => Rupiah::format($unpaid)]),
                ]);
            }

            $locked->forceFill([
                'receipt_number' => $this->generateNumber->handle(DocumentType::Receipt, $locked->payment_date),
                'verified_at' => now(),
                'verified_by' => $actor->id,
            ]);
        }, $actor);
    }
}

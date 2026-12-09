<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VoidInvoice
{
    public function __construct(private TransitionInvoice $transition) {}

    /**
     * The delivery notes go back to uninvoiced and the order's invoiced quantities go down, which
     * unlocks prices, discount and taxes of the order again.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException without a reason, or when a payment was recorded.
     */
    public function handle(Invoice $invoice, User $actor, string $reason): Invoice
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['void_reason' => __('A reason is required to void a document.')]);
        }

        return $this->transition->handle($invoice, InvoiceDocumentStatus::Voided, DeliveryInvoiceStatus::Uninvoiced, function (Invoice $locked) use ($actor, $reason): void {
            // A closed invoice can only be voided when it never had anything to pay.
            if ($locked->status === InvoiceDocumentStatus::Closed && ! $locked->isVoidable()) {
                throw InvalidStatusTransition::between($locked->status, InvoiceDocumentStatus::Voided);
            }

            if ($locked->pending_payment_count > 0) {
                throw ValidationException::withMessages([
                    'void_reason' => __('Finish (verify, reject or delete) the payments waiting for verification first.'),
                ]);
            }

            if ($locked->paid_amount > 0) {
                throw ValidationException::withMessages(['void_reason' => __('An invoice with payments cannot be voided.')]);
            }

            $locked->forceFill(['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => trim($reason)]);
        }, $actor);
    }
}

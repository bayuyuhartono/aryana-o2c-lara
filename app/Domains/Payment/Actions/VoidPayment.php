<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VoidPayment
{
    public function __construct(private TransitionPayment $transition) {}

    /**
     * The invoice (and through it the order) may open again. The receipt number is never reused.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException without a reason.
     */
    public function handle(Payment $payment, User $actor, string $reason): Payment
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['void_reason' => __('A reason is required to void a document.')]);
        }

        return $this->transition->handle($payment, PaymentStatus::Voided, fn (Payment $locked) => $locked->forceFill([
            'voided_at' => now(),
            'voided_by' => $actor->id,
            'void_reason' => trim($reason),
        ]), $actor);
    }
}

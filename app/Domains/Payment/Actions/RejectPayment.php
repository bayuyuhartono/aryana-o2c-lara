<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class RejectPayment
{
    public function __construct(private TransitionPayment $transition) {}

    /**
     * A rejected payment never counts and gets no receipt number.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException without a reason.
     */
    public function handle(Payment $payment, User $actor, string $reason): Payment
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['rejection_reason' => __('A reason is required to reject a payment.')]);
        }

        return $this->transition->handle($payment, PaymentStatus::Rejected, fn (Payment $locked) => $locked->forceFill([
            'rejected_at' => now(),
            'rejected_by' => $actor->id,
            'rejection_reason' => trim($reason),
        ]), $actor);
    }
}

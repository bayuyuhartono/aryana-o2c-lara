<?php

namespace App\Domains\Payment\Policies;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Models\User;

/**
 * Permissions only; whether a change is legal for the status is decided by the actions.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payment.read');
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->can('payment.read');
    }

    public function create(User $user): bool
    {
        return $user->can('payment.create');
    }

    /**
     * Edit a pending payment.
     */
    public function update(User $user, Payment $payment): bool
    {
        return $user->can('payment.update');
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->can('payment.delete');
    }

    /**
     * Verify, reject and void.
     */
    public function approve(User $user, Payment $payment): bool
    {
        return $user->can('payment.approve');
    }

    /**
     * A receipt exists once a payment is verified; a voided one is printed as cancelled. Pending and
     * rejected payments have no receipt number and cannot be printed.
     */
    public function print(User $user, Payment $payment): bool
    {
        return $user->can('payment.print') && in_array($payment->status, [PaymentStatus::Verified, PaymentStatus::Voided], true);
    }
}

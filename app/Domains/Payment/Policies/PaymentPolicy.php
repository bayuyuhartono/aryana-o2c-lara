<?php

namespace App\Domains\Payment\Policies;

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
}

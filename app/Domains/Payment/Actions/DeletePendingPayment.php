<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class DeletePendingPayment
{
    /**
     * A pending payment has no receipt number yet, so it can be removed.
     *
     * @throws InvalidStatusTransition when the payment is no longer pending.
     */
    public function handle(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($locked->status !== PaymentStatus::Pending) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $locked->delete();
        });
    }
}

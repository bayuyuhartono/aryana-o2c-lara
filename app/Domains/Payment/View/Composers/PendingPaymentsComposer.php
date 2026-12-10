<?php

namespace App\Domains\Payment\View\Composers;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use Illuminate\View\View;

/**
 * Gives the sidebar the number of payments waiting for verification, only to users who may verify them.
 * One light count query per request.
 */
class PendingPaymentsComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();

        $view->with('pendingPaymentCount', $user?->can('payment.approve')
            ? Payment::query()->where('status', PaymentStatus::Pending)->count()
            : null);
    }
}

<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Events\InvoicePaidAmountChanged;
use App\Domains\Payment\Events\PendingPaymentCountChanged;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The single path for verify, reject and void. Lock order is purchase order, then invoice, then the
 * payment, because the effects can reach the order. When the verified total changes (verify and
 * void), the absolute total is announced inside the same transaction and locks.
 */
class TransitionPayment
{
    public function __construct(private CalculatePaymentTotals $totals) {}

    /**
     * @param  Closure(Payment, Invoice, int): void  $prepare  Runs after the transition check, inside all locks; gets the verified total.
     *
     * @throws InvalidStatusTransition
     */
    public function handle(Payment $payment, PaymentStatus $next, Closure $prepare, User $actor): Payment
    {
        $invoiceId = $payment->invoice_id;

        // Read outside the transaction on purpose: under REPEATABLE READ a plain read inside it would fix the
        // snapshot before the locks are taken, and the totals read after the locks would miss a concurrent commit.
        $purchaseOrderId = Invoice::query()->whereKey($invoiceId)->value('purchase_order_id');

        return DB::transaction(function () use ($payment, $next, $prepare, $actor, $invoiceId, $purchaseOrderId): Payment {
            PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrderId);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $previous = $locked->status;

            if (! $previous->canTransitionTo($next)) {
                throw InvalidStatusTransition::between($previous, $next);
            }

            $prepare($locked, $invoice, $this->totals->verified($invoice));
            $locked->forceFill(['status' => $next]);
            $changed = array_keys($locked->getDirty());
            $old = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getRawOriginal($key)])->all();
            $new = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getAttributes()[$key]])->all();
            $locked->saveQuietly();

            PendingPaymentCountChanged::dispatch($invoice->id, $this->totals->pendingCount($invoice));

            if (in_array($next, [PaymentStatus::Verified, PaymentStatus::Voided], true)) {
                InvoicePaidAmountChanged::dispatch($invoice->id, $this->totals->verified($invoice));
            }

            activity(AuditLog::NAME)
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($next->value)
                ->withChanges(['old' => $old, 'attributes' => $new])
                ->log('Payment '.($locked->receipt_number ?? "#{$locked->id}")." {$next->value}");

            return $locked;
        });
    }
}

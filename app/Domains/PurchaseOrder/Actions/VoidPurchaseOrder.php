<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Events\PurchaseOrderUnlinkedFromQuotation;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VoidPurchaseOrder
{
    public function __construct(private TransitionPurchaseOrder $transition) {}

    /**
     * @throws InvalidStatusTransition
     * @throws ValidationException without a reason, or when something was delivered or invoiced.
     */
    public function handle(PurchaseOrder $purchaseOrder, User $actor, string $reason): PurchaseOrder
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['void_reason' => __('A reason is required to void a document.')]);
        }

        return $this->transition->handle($purchaseOrder, PurchaseOrderStatus::Voided, function (PurchaseOrder $locked) use ($actor, $reason): void {
            if ($locked->hasFulfilment()) {
                throw ValidationException::withMessages([
                    'void_reason' => __('An order with deliveries or invoices cannot be voided.'),
                ]);
            }

            $locked->forceFill(['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => trim($reason)]);

            if ($locked->quotation_id !== null) {
                PurchaseOrderUnlinkedFromQuotation::dispatch($locked->quotation_id, $actor);
            }
        }, $actor);
    }
}

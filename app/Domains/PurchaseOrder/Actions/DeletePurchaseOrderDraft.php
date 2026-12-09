<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Events\PurchaseOrderUnlinkedFromQuotation;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeletePurchaseOrderDraft
{
    /**
     * @throws InvalidStatusTransition when the order is no longer a draft.
     */
    public function handle(PurchaseOrder $purchaseOrder, User $actor): void
    {
        DB::transaction(function () use ($purchaseOrder, $actor): void {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->getKey());

            if ($locked->status !== PurchaseOrderStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $locked->delete();

            if ($locked->quotation_id !== null) {
                PurchaseOrderUnlinkedFromQuotation::dispatch($locked->quotation_id, $actor);
            }
        });
    }
}

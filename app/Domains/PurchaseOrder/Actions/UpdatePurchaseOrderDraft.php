<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdatePurchaseOrderDraft
{
    public function __construct(private SavePurchaseOrderDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidStatusTransition when the order is no longer a draft.
     */
    public function handle(PurchaseOrder $purchaseOrder, array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $data, $actor): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->getKey());

            if ($locked->status !== PurchaseOrderStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            return $this->saveDraft->handle($locked, $data, $actor);
        });
    }
}

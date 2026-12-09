<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreatePurchaseOrderDraft
{
    public function __construct(private SavePurchaseOrderDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $actor): PurchaseOrder {
            $purchaseOrder = new PurchaseOrder;
            $purchaseOrder->forceFill(['status' => PurchaseOrderStatus::Draft, 'created_by' => $actor->id]);

            return $this->saveDraft->handle($purchaseOrder, $data, $actor);
        });
    }
}

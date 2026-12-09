<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNoteItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;

/**
 * The delivered quantity per order line, from the delivery notes themselves: the sum over ISSUED
 * notes. Drafts and voided notes do not count. Call it inside the purchase order lock.
 */
class CalculateDeliveredQuantities
{
    /**
     * @return array<int, int> purchase order item id => delivered quantity, zeros included
     */
    public function delivered(PurchaseOrder $purchaseOrder): array
    {
        $sums = DeliveryNoteItem::query()
            ->selectRaw('purchase_order_item_id, SUM(quantity) as total')
            ->whereIn('purchase_order_item_id', $purchaseOrder->items()->select('id'))
            ->whereHas('deliveryNote', fn ($query) => $query->where('status', DeliveryNoteStatus::Issued))
            ->groupBy('purchase_order_item_id')
            ->pluck('total', 'purchase_order_item_id');

        return $purchaseOrder->items()->pluck('id')
            ->mapWithKeys(fn (int $id): array => [$id => (int) ($sums[$id] ?? 0)])
            ->all();
    }

    /**
     * @return array<int, int> purchase order item id => quantity still to deliver
     */
    public function remaining(PurchaseOrder $purchaseOrder): array
    {
        $delivered = $this->delivered($purchaseOrder);

        return $purchaseOrder->items()->get()
            ->mapWithKeys(fn (PurchaseOrderItem $item): array => [$item->id => max(0, $item->quantity - $delivered[$item->id])])
            ->all();
    }
}

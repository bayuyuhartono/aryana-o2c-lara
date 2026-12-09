<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\DeliveryStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;

/**
 * The one place that decides an order's delivery status, from the delivered_quantity columns of its
 * own lines (the Delivery tables are never read). Used when deliveries change and when a revision
 * changes quantities or lines.
 */
class ResolveDeliveryStatus
{
    public function handle(PurchaseOrder $purchaseOrder): DeliveryStatus
    {
        $items = $purchaseOrder->items()->get();

        return match (true) {
            $items->every(fn (PurchaseOrderItem $item): bool => $item->delivered_quantity === 0) => DeliveryStatus::NotDelivered,
            $items->every(fn (PurchaseOrderItem $item): bool => $item->delivered_quantity >= $item->quantity) => DeliveryStatus::FullyDelivered,
            default => DeliveryStatus::PartiallyDelivered,
        };
    }
}

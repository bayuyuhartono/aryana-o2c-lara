<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\DeliveryStatus;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\Shared\Support\AuditLog;

/**
 * Closes or reopens an order from its own columns only (the Delivery, Invoice and Payment tables are
 * never read): Closed when it is fully delivered, every line is fully invoiced and no invoice waits
 * for payment; Issued again when one of those stops being true. Draft and voided orders are left
 * alone. Call it inside the purchase order lock.
 */
class ResolvePurchaseOrderClosure
{
    public function handle(PurchaseOrder $purchaseOrder): PurchaseOrderStatus
    {
        $purchaseOrder->refresh();

        if (! in_array($purchaseOrder->status, [PurchaseOrderStatus::Issued, PurchaseOrderStatus::Closed], true)) {
            return $purchaseOrder->status;
        }

        $isSettled = $purchaseOrder->delivery_status === DeliveryStatus::FullyDelivered
            && $purchaseOrder->open_invoice_count === 0
            && $purchaseOrder->items()->get()->every(fn (PurchaseOrderItem $item): bool => $item->invoiced_quantity >= $item->quantity);
        $next = $isSettled ? PurchaseOrderStatus::Closed : PurchaseOrderStatus::Issued;

        if ($next === $purchaseOrder->status) {
            return $next;
        }

        $previous = $purchaseOrder->status;
        $purchaseOrder->forceFill(['status' => $next])->saveQuietly();

        activity(AuditLog::NAME)
            ->performedOn($purchaseOrder)
            ->event($next === PurchaseOrderStatus::Closed ? 'closed' : 'reopened')
            ->withChanges(['old' => ['status' => $previous->value], 'attributes' => ['status' => $next->value]])
            ->log("Purchase order {$purchaseOrder->display_number} ".($next === PurchaseOrderStatus::Closed ? 'closed' : 'reopened'));

        return $next;
    }
}

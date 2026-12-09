<?php

namespace App\Domains\PurchaseOrder\Listeners;

use App\Domains\Delivery\Events\DeliveredQuantitiesChanged;
use App\Domains\PurchaseOrder\Actions\ResolveDeliveryStatus;
use App\Domains\PurchaseOrder\Actions\ResolvePurchaseOrderClosure;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Support\AuditLog;

/**
 * Writes the absolute delivered totals and recalculates delivery_status. Idempotent. Runs
 * synchronously inside the delivery note transaction, which already holds the PO lock.
 */
class RefreshPurchaseOrderDelivery
{
    public function __construct(
        private ResolveDeliveryStatus $resolveDeliveryStatus,
        private ResolvePurchaseOrderClosure $resolveClosure,
    ) {}

    public function handle(DeliveredQuantitiesChanged $event): void
    {
        $purchaseOrder = PurchaseOrder::query()->findOrFail($event->purchaseOrderId);
        $items = $purchaseOrder->items()->get();

        foreach ($items as $item) {
            if (array_key_exists($item->id, $event->deliveredByItem)) {
                $item->forceFill(['delivered_quantity' => $event->deliveredByItem[$item->id]])->saveQuietly();
            }
        }

        $previous = $purchaseOrder->delivery_status;
        $status = $this->resolveDeliveryStatus->handle($purchaseOrder);

        if ($status !== $previous) {
            $purchaseOrder->forceFill(['delivery_status' => $status])->saveQuietly();
        }

        if ($status !== $previous) {
            activity(AuditLog::NAME)
                ->performedOn($purchaseOrder)
                ->event('delivery_status_changed')
                ->withChanges(['old' => ['delivery_status' => $previous->value], 'attributes' => ['delivery_status' => $status->value]])
                ->log("Purchase order {$purchaseOrder->display_number} delivery status {$status->value}");
        }

        $this->resolveClosure->handle($purchaseOrder);
    }
}

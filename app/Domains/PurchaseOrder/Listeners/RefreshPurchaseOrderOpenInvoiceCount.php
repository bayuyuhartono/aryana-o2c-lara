<?php

namespace App\Domains\PurchaseOrder\Listeners;

use App\Domains\Invoice\Events\OpenInvoiceCountChanged;
use App\Domains\PurchaseOrder\Actions\ResolvePurchaseOrderClosure;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;

/**
 * Writes open_invoice_count and re-evaluates closing. Idempotent; runs inside the invoice or
 * payment transaction, which holds the PO lock.
 */
class RefreshPurchaseOrderOpenInvoiceCount
{
    public function __construct(private ResolvePurchaseOrderClosure $resolveClosure) {}

    public function handle(OpenInvoiceCountChanged $event): void
    {
        $purchaseOrder = PurchaseOrder::query()->findOrFail($event->purchaseOrderId);

        if ($purchaseOrder->open_invoice_count !== $event->openInvoiceCount) {
            $purchaseOrder->forceFill(['open_invoice_count' => $event->openInvoiceCount])->saveQuietly();
        }

        $this->resolveClosure->handle($purchaseOrder);
    }
}

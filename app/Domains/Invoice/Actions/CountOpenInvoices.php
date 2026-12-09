<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;

/**
 * Invoices of the order that wait for payment: Issued or PartiallyPaid.
 */
class CountOpenInvoices
{
    public function handle(PurchaseOrder|int $purchaseOrder): int
    {
        return Invoice::query()
            ->where('purchase_order_id', $purchaseOrder instanceof PurchaseOrder ? $purchaseOrder->id : $purchaseOrder)
            ->whereIn('status', [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid])
            ->count();
    }
}

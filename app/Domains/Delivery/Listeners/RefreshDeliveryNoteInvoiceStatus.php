<?php

namespace App\Domains\Delivery\Listeners;

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Events\DeliveryNotesInvoiceStatusChanged;

/**
 * Writes invoice_status on the delivery notes. Idempotent; runs inside the invoice transaction.
 */
class RefreshDeliveryNoteInvoiceStatus
{
    public function handle(DeliveryNotesInvoiceStatusChanged $event): void
    {
        foreach ($event->statusByDeliveryNote as $id => $status) {
            DeliveryNote::query()->whereKey($id)->where('invoice_status', '!=', $status->value)->update(['invoice_status' => $status->value]);
        }
    }
}

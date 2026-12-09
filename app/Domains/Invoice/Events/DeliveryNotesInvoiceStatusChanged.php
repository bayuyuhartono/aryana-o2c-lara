<?php

namespace App\Domains\Invoice\Events;

use App\Domains\Delivery\Enums\InvoiceStatus;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The billing status of the delivery notes of an invoice that was just issued or voided. Same
 * in-transaction, absolute-value pattern as InvoicedQuantitiesChanged (not after commit on purpose).
 */
class DeliveryNotesInvoiceStatusChanged
{
    use Dispatchable;

    /**
     * @param  array<int, InvoiceStatus>  $statusByDeliveryNote  delivery note id => new status
     */
    public function __construct(public array $statusByDeliveryNote) {}
}

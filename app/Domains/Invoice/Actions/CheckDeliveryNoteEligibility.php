<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Support\Collection;

/**
 * A delivery note can be billed when it belongs to the order, is Issued and is on no other active
 * invoice. A delivery note is billed whole (decision #12).
 */
class CheckDeliveryNoteEligibility
{
    /**
     * @param  Collection<int, DeliveryNote>  $notes
     * @return array<int, string> delivery note id => reason, for the notes that cannot be billed
     */
    public function handle(PurchaseOrder $purchaseOrder, Collection $notes, ?int $exceptInvoiceId = null): array
    {
        $onActiveInvoice = Invoice::query()
            ->whereIn('status', InvoiceDocumentStatus::active())
            ->when($exceptInvoiceId !== null, fn ($query) => $query->whereKeyNot($exceptInvoiceId))
            ->join('invoice_delivery_notes', 'invoice_delivery_notes.invoice_id', '=', 'invoices.id')
            ->whereIn('invoice_delivery_notes.delivery_note_id', $notes->modelKeys())
            ->pluck('invoice_delivery_notes.delivery_note_id')
            ->flip();
        $errors = [];

        foreach ($notes as $note) {
            $errors[$note->id] = match (true) {
                $note->purchase_order_id !== $purchaseOrder->id => __('This delivery note belongs to another purchase order.'),
                $note->status !== DeliveryNoteStatus::Issued => __('Only issued delivery notes can be invoiced.'),
                $note->invoice_status !== InvoiceStatus::Uninvoiced, $onActiveInvoice->has($note->id) => __('This delivery note has already been invoiced.'),
                default => null,
            };
        }

        return array_filter($errors);
    }
}

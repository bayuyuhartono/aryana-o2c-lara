<?php

namespace App\Domains\Delivery\Print;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Delivery\Models\DeliveryNoteItem;
use App\Domains\Shared\Print\CompanyProfile;
use Carbon\CarbonInterface;

/**
 * The single source for what a printed delivery note says, used by both the dot matrix page and the
 * A4 PDF so their contents are identical. A delivery note carries no prices.
 */
class BuildDeliveryNotePrintData
{
    /**
     * @return array{
     *     company: array<string, mixed>, title: string, number: string, date: CarbonInterface,
     *     voided: array{at: CarbonInterface|null, reason: string|null}|null,
     *     purchase_order_number: string|null, customer_po_number: string|null,
     *     customer: array{name: string, address: string}, vehicle_number: string|null,
     *     driver_name: string|null, recipient_name: string|null, notes: string|null,
     *     items: list<array{no: int, code: string, name: string, quantity: int, notes: string|null}>,
     *     back_url: string
     * }
     */
    public function handle(DeliveryNote $deliveryNote): array
    {
        $deliveryNote->loadMissing(['items', 'purchaseOrder', 'customer']);
        $customer = $deliveryNote->customer_snapshot ?? $deliveryNote->customer->only(['company_name']);

        return [
            'company' => CompanyProfile::toArray(),
            'title' => __('DELIVERY NOTE'),
            'number' => (string) $deliveryNote->number,
            'date' => $deliveryNote->document_date,
            'voided' => $deliveryNote->status === DeliveryNoteStatus::Voided
                ? ['at' => $deliveryNote->voided_at, 'reason' => $deliveryNote->void_reason]
                : null,
            'purchase_order_number' => $deliveryNote->purchaseOrder->display_number,
            'customer_po_number' => $deliveryNote->purchaseOrder->customer_po_number,
            'customer' => [
                'name' => (string) $customer['company_name'],
                // The address on the note itself is the shipping address chosen for this delivery.
                'address' => $deliveryNote->shipping_address,
            ],
            'vehicle_number' => $deliveryNote->vehicle_number,
            'driver_name' => $deliveryNote->driver_name,
            'recipient_name' => $deliveryNote->recipient_name,
            'notes' => $deliveryNote->notes,
            'items' => $deliveryNote->items->values()->map(fn (DeliveryNoteItem $item, int $index): array => [
                'no' => $index + 1,
                'code' => $item->product_code,
                'name' => $item->product_name,
                'quantity' => $item->quantity,
                'notes' => $item->notes,
            ])->all(),
            'back_url' => route('delivery-notes.show', $deliveryNote),
        ];
    }
}

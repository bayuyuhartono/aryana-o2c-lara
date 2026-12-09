<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Delivery\Models\DeliveryNoteItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Support\DocumentCalculator;
use Illuminate\Support\Collection;

/**
 * Invoice lines from delivery note lines: quantity from the note, price from the order line.
 */
class BuildInvoiceLines
{
    public function __construct(private DocumentCalculator $calculator) {}

    /**
     * @param  Collection<int, DeliveryNote>  $notes
     * @return list<array<string, mixed>>
     */
    public function handle(PurchaseOrder $purchaseOrder, Collection $notes): array
    {
        $orderItems = $purchaseOrder->items()->get()->keyBy('id');
        $lines = [];

        foreach ($notes->sortBy('id') as $note) {
            /** @var DeliveryNoteItem $line */
            foreach ($note->items()->get() as $line) {
                $orderItem = $orderItems->get($line->purchase_order_item_id);

                if ($orderItem === null) {
                    continue;
                }

                $lines[] = [
                    'delivery_note_item_id' => $line->id,
                    'purchase_order_item_id' => $orderItem->id,
                    'product_id' => $orderItem->product_id,
                    'product_code' => $orderItem->product_code,
                    'product_name' => $orderItem->product_name,
                    'quantity' => $line->quantity,
                    'unit_price' => $orderItem->unit_price,
                    'line_total' => $this->calculator->lineSubtotal($line->quantity, $orderItem->unit_price)->toInt(),
                ];
            }
        }

        return $lines;
    }
}

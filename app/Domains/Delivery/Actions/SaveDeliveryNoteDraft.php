<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Shared by create and update. Lines with quantity 0 are dropped. The remaining-quantity check here
 * is only a convenience; the binding one happens when the note is issued. Call it in a transaction.
 */
class SaveDeliveryNoteDraft
{
    public function __construct(private CalculateDeliveredQuantities $delivered) {}

    /**
     * @param  array<string, mixed>  $data  Header fields plus "items": list of purchase_order_item_id, quantity, notes.
     *
     * @throws ValidationException
     */
    public function handle(DeliveryNote $note, PurchaseOrder $purchaseOrder, array $data): DeliveryNote
    {
        $lines = array_values(array_filter($data['items'] ?? [], fn (array $line): bool => (int) $line['quantity'] > 0));
        $orderItems = $purchaseOrder->items()->get()->keyBy('id');
        $remaining = $this->delivered->remaining($purchaseOrder);
        $errors = [];
        $seen = [];

        if ($lines === []) {
            $errors['items'] = __('Enter a quantity for at least one item.');
        }

        foreach ($lines as $index => $line) {
            $id = (int) $line['purchase_order_item_id'];

            if (! $orderItems->has($id) || isset($seen[$id])) {
                $errors["items.{$index}.purchase_order_item_id"] = __('This line does not belong to the order.');
            } elseif ((int) $line['quantity'] > $remaining[$id]) {
                $errors["items.{$index}.quantity"] = __('The quantity exceeds the remaining :remaining.', ['remaining' => $remaining[$id]]);
            }

            $seen[$id] = true;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $note->fill(Arr::only($data, $note->getFillable()))->save();
        $note->items()->delete();

        foreach ($lines as $line) {
            $orderItem = $orderItems->get((int) $line['purchase_order_item_id']);

            $note->items()->create([
                'purchase_order_item_id' => $orderItem->id,
                'product_id' => $orderItem->product_id,
                'product_code' => $orderItem->product_code,
                'product_name' => $orderItem->product_name,
                'quantity' => (int) $line['quantity'],
                'notes' => filled($line['notes'] ?? null) ? $line['notes'] : null,
            ]);
        }

        return $note;
    }
}

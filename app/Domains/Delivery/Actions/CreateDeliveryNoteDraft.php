<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateDeliveryNoteDraft
{
    public function __construct(private SaveDeliveryNoteDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data  See SaveDeliveryNoteDraft. shipping_address defaults to the customer's.
     *
     * @throws ValidationException when the order is not issued, or the lines are invalid.
     */
    public function handle(PurchaseOrder $purchaseOrder, array $data, User $actor): DeliveryNote
    {
        return DB::transaction(function () use ($purchaseOrder, $data, $actor): DeliveryNote {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->getKey());

            if ($order->status !== PurchaseOrderStatus::Issued) {
                throw ValidationException::withMessages(['purchase_order' => __('Delivery notes can only be made for an issued purchase order.')]);
            }

            $note = new DeliveryNote;
            $note->forceFill([
                'status' => DeliveryNoteStatus::Draft,
                'purchase_order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'created_by' => $actor->id,
            ]);

            $data['shipping_address'] = filled($data['shipping_address'] ?? null) ? $data['shipping_address'] : $order->customer->shipping_address;

            return $this->saveDraft->handle($note, $order, $data);
        });
    }
}

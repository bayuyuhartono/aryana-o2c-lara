<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class IssueDeliveryNote
{
    public function __construct(
        private TransitionDeliveryNote $transition,
        private CalculateDeliveredQuantities $delivered,
        private GenerateDocumentNumber $generateNumber,
    ) {}

    /**
     * The remaining quantity is checked here, inside the purchase order lock; this is the check that
     * decides. A failure uses no number.
     *
     * @throws InvalidStatusTransition
     * @throws ValidationException when the order is not issued, a line is gone, or a quantity exceeds what is left.
     */
    public function handle(DeliveryNote $note, User $actor): DeliveryNote
    {
        return $this->transition->handle($note, DeliveryNoteStatus::Issued, function (DeliveryNote $locked, PurchaseOrder $purchaseOrder) use ($actor): void {
            if ($purchaseOrder->status !== PurchaseOrderStatus::Issued) {
                throw ValidationException::withMessages(['purchase_order' => __('Delivery notes can only be issued for an issued purchase order.')]);
            }

            $remaining = $this->delivered->remaining($purchaseOrder);
            $errors = [];

            foreach ($locked->items()->get()->values() as $index => $line) {
                if ($line->purchase_order_item_id === null || ! array_key_exists($line->purchase_order_item_id, $remaining)) {
                    $errors["items.{$index}.quantity"] = __('This line no longer exists on the purchase order.');
                } elseif ($line->quantity > $remaining[$line->purchase_order_item_id]) {
                    $errors["items.{$index}.quantity"] = __('The quantity exceeds the remaining :remaining.', ['remaining' => $remaining[$line->purchase_order_item_id]]);
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $locked->forceFill([
                'customer_snapshot' => $locked->customer->only([
                    'code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address',
                ]),
                'number' => $this->generateNumber->handle(DocumentType::DeliveryNote, $locked->document_date),
                'issued_at' => now(),
                'issued_by' => $actor->id,
            ]);
        }, $actor);
    }
}

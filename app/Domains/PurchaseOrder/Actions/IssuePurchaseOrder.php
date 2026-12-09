<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class IssuePurchaseOrder
{
    public function __construct(
        private TransitionPurchaseOrder $transition,
        private CalculatePurchaseOrderTotals $calculateTotals,
        private GenerateDocumentNumber $generateNumber,
        private SyncPurchaseOrderToMasterData $syncToMasterData,
    ) {}

    /**
     * @throws InvalidStatusTransition
     * @throws ValidationException when the customer or a product is inactive, or the sync conflicts.
     */
    public function handle(PurchaseOrder $purchaseOrder, User $actor): PurchaseOrder
    {
        return $this->transition->handle(
            $purchaseOrder,
            PurchaseOrderStatus::Issued,
            function (PurchaseOrder $locked) use ($actor): void {
                // Closed may move back to Issued, but only through the closing rules, never by issuing.
                if ($locked->status !== PurchaseOrderStatus::Draft) {
                    throw InvalidStatusTransition::between($locked->status, PurchaseOrderStatus::Issued);
                }

                $customer = $locked->customer;
                $items = $locked->items()->with('product')->get();
                $errors = [];

                if (! $customer->is_active) {
                    $errors['customer_id'] = __('The customer is inactive.');
                }

                if ($items->isEmpty()) {
                    $errors['items'] = __('Add at least one item.');
                }

                foreach ($items->values() as $index => $item) {
                    if (! $item->product->is_active) {
                        $errors["items.{$index}.product_id"] = __('Product :code is inactive.', ['code' => $item->product->code]);
                    }
                }

                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                $items->each(fn (PurchaseOrderItem $item) => $item->update([
                    'product_code' => $item->product->code,
                    'product_name' => $item->product->name,
                ]));

                $this->calculateTotals->handle($locked);

                $locked->forceFill([
                    'customer_snapshot' => $customer->only([
                        'code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address',
                    ]),
                    'number' => $this->generateNumber->handle(DocumentType::PurchaseOrder, $locked->document_date),
                    'issued_at' => now(),
                    'issued_by' => $actor->id,
                ]);
            },
            $actor,
            fn (PurchaseOrder $issued) => $this->syncToMasterData->handle($issued, $actor),
        );
    }
}

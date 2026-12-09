<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Events\PurchaseOrderLinkedToQuotation;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft order copied from an approved quotation, with each BOM pulled from the product template.
 */
class ConvertQuotationToPurchaseOrder
{
    public function __construct(
        private WritePurchaseOrderItems $writeItems,
        private CalculatePurchaseOrderTotals $calculateTotals,
    ) {}

    /**
     * @throws ValidationException when the quotation is not approved or already has an active order.
     */
    public function handle(Quotation $quotation, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($quotation, $actor): PurchaseOrder {
            // The lock serialises conversions of the same quotation.
            $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());
            $hasActiveOrder = PurchaseOrder::query()
                ->where('quotation_id', $locked->id)
                ->where('status', '!=', PurchaseOrderStatus::Voided)
                ->lockForUpdate()
                ->exists();

            if ($locked->status !== QuotationStatus::Approved || $hasActiveOrder) {
                throw ValidationException::withMessages([
                    'quotation' => __('Only an approved quotation without an active purchase order can be converted.'),
                ]);
            }

            $purchaseOrder = new PurchaseOrder;
            $purchaseOrder->forceFill([
                ...$locked->only([
                    'customer_id', 'payment_term_days', 'payment_terms_note', 'discount_type', 'discount_value',
                    'apply_vat', 'apply_income_tax23', 'notes',
                ]),
                'document_date' => today(),
                'quotation_id' => $locked->id,
                'status' => PurchaseOrderStatus::Draft,
                'created_by' => $actor->id,
            ])->save();

            foreach ($locked->items()->with('product')->get() as $line) {
                $item = $purchaseOrder->items()->create([
                    ...$line->only(['product_id', 'product_code', 'product_name', 'quantity', 'unit_price', 'line_subtotal', 'notes', 'position']),
                    'quotation_item_id' => $line->id,
                    'sync_bom_to_master' => $actor->can('material.sync_master'),
                    'baseline_bom' => $this->writeItems->templateBom($line->product),
                ]);
                $item->materials()->createMany($this->writeItems->templateRows($line->product));
            }

            $this->calculateTotals->handle($purchaseOrder)->save();

            PurchaseOrderLinkedToQuotation::dispatch($locked->id, $actor);

            return $purchaseOrder;
        });
    }
}

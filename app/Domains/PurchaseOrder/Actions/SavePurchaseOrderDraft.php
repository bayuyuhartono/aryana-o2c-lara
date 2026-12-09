<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\Customer\Models\Customer;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Enums\DiscountType;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Header rules shared by drafts and revisions. Call it inside a transaction.
 */
class SavePurchaseOrderDraft
{
    public function __construct(
        private WritePurchaseOrderItems $writeItems,
        private CalculatePurchaseOrderTotals $calculateTotals,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Header fields plus "items" (see WritePurchaseOrderItems).
     *
     * @throws ValidationException
     */
    public function handle(PurchaseOrder $purchaseOrder, array $data, User $actor): PurchaseOrder
    {
        $this->validateCustomer($purchaseOrder, (int) ($data['customer_id'] ?? 0));
        $this->fillHeader($purchaseOrder, Arr::only($data, ['document_date', 'customer_id']) + $data);
        $purchaseOrder->save();
        $this->writeItems->handle($purchaseOrder, $data['items'] ?? [], $actor);
        $this->calculateTotals->handle($purchaseOrder)->save();

        return $purchaseOrder;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when a fixed discount is not whole rupiah.
     */
    public function fillHeader(PurchaseOrder $purchaseOrder, array $data): void
    {
        $type = $data['discount_type'] ?? null;
        $type = is_string($type) ? DiscountType::from($type) : $type;

        if ($type === DiscountType::Nominal && BigDecimal::of((string) $data['discount_value'])->strippedOfTrailingZeros()->getScale() > 0) {
            throw ValidationException::withMessages(['discount_value' => __('A fixed discount must be a whole rupiah amount.')]);
        }

        $purchaseOrder->fill([
            ...Arr::only($data, $purchaseOrder->getFillable()),
            'apply_vat' => (bool) ($data['apply_vat'] ?? false),
            'apply_income_tax23' => (bool) ($data['apply_income_tax23'] ?? false),
            'discount_type' => $type,
            'discount_value' => $type === null ? null : $data['discount_value'],
        ]);
    }

    private function validateCustomer(PurchaseOrder $purchaseOrder, int $customerId): void
    {
        // A converted order stays with the quotation's customer.
        if ($purchaseOrder->quotation_id !== null && $purchaseOrder->exists && $customerId !== $purchaseOrder->customer_id) {
            throw ValidationException::withMessages(['customer_id' => __('The customer comes from the quotation and cannot be changed.')]);
        }

        $customer = Customer::query()->find($customerId);
        $unchanged = $purchaseOrder->exists && $purchaseOrder->customer_id === $customerId;

        if ($customer === null || (! $customer->is_active && ! $unchanged)) {
            throw ValidationException::withMessages(['customer_id' => __('Choose an active customer.')]);
        }
    }
}

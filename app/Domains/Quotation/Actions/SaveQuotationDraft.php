<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Support\DocumentCalculator;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Shared by create and update: validates domain rules, replaces the lines and recalculates totals.
 * Call it inside a transaction.
 *
 * Inactive customers and products are rejected unless already on this draft.
 */
class SaveQuotationDraft
{
    public function __construct(
        private DocumentCalculator $calculator,
        private CalculateQuotationTotals $calculateTotals,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Header fields plus "items": list of product_id, quantity, unit_price, notes.
     * @param  list<int>  $keptProductIds  Inactive products that may stay on the draft.
     *
     * @throws ValidationException
     */
    public function handle(Quotation $quotation, array $data, array $keptProductIds = [], ?int $keptCustomerId = null): Quotation
    {
        $items = array_values($data['items'] ?? []);
        $products = Product::query()->whereKey(Arr::pluck($items, 'product_id'))->get()->keyBy('id');
        $this->validate($data, $items, $products->all(), $keptProductIds, $keptCustomerId);

        $quotation->fill([
            ...Arr::only($data, $quotation->getFillable()),
            'apply_vat' => (bool) ($data['apply_vat'] ?? false),
            'apply_income_tax23' => (bool) ($data['apply_income_tax23'] ?? false),
            'discount_type' => $data['discount_type'] ?? null,
            'discount_value' => ($data['discount_type'] ?? null) === null ? null : $data['discount_value'],
        ])->save();

        $quotation->items()->delete();

        foreach ($items as $index => $item) {
            $product = $products->get($item['product_id']);

            $quotation->items()->create([
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'quantity' => (int) $item['quantity'],
                'unit_price' => (int) $item['unit_price'],
                'line_subtotal' => $this->calculator->lineSubtotal((int) $item['quantity'], (int) $item['unit_price'])->toInt(),
                'notes' => $item['notes'] ?? null,
                'position' => $index + 1,
            ]);
        }

        $this->calculateTotals->handle($quotation)->save();

        return $quotation->unsetRelation('items');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, Product>  $products
     * @param  list<int>  $keptProductIds
     */
    private function validate(array $data, array $items, array $products, array $keptProductIds, ?int $keptCustomerId): void
    {
        $errors = [];
        $customer = Customer::query()->find($data['customer_id'] ?? null);

        if ($customer === null || (! $customer->is_active && $customer->id !== $keptCustomerId)) {
            $errors['customer_id'] = __('Choose an active customer.');
        }

        if (Carbon::parse($data['valid_until'])->lt(Carbon::parse($data['document_date']))) {
            $errors['valid_until'] = __('The validity date may not be before the document date.');
        }

        if (($data['discount_type'] ?? null) !== null && $this->isFractionalNominal($data)) {
            $errors['discount_value'] = __('A fixed discount must be a whole rupiah amount.');
        }

        if ($items === []) {
            $errors['items'] = __('Add at least one item.');
        }

        foreach ($items as $index => $item) {
            $product = $products[(int) $item['product_id']] ?? null;

            if ($product === null || (! $product->is_active && ! in_array($product->id, $keptProductIds, true))) {
                $errors["items.{$index}.product_id"] = __('Choose an active product.');
            }

            if ((int) $item['quantity'] < 1) {
                $errors["items.{$index}.quantity"] = __('The quantity must be at least 1.');
            }

            if ((int) $item['unit_price'] < 0) {
                $errors["items.{$index}.unit_price"] = __('The unit price may not be negative.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isFractionalNominal(array $data): bool
    {
        $type = $data['discount_type'] instanceof DiscountType ? $data['discount_type'] : DiscountType::from($data['discount_type']);

        return $type === DiscountType::Nominal
            && BigDecimal::of((string) $data['discount_value'])->strippedOfTrailingZeros()->getScale() > 0;
    }
}

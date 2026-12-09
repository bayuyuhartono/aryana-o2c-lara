<?php

namespace App\Domains\Quotation\Http\Requests;

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Enums\DiscountType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Types and limits only; domain rules (active records, discount ceiling, tax rates) are enforced by
 * the draft actions, which report errors on the same keys. Totals are never read from the request.
 */
class StoreQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Quotation::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['bail', 'required', 'integer', Rule::exists(Customer::class, 'id')],
            'document_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'valid_until' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:document_date'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'payment_terms_note' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['nullable', 'string', Rule::enum(DiscountType::class)],
            'discount_value' => ['nullable', 'required_with:discount_type', ...$this->discountValueRules()],
            'apply_discount' => ['nullable', 'boolean'],
            'apply_vat' => ['boolean'],
            'apply_income_tax23' => ['boolean'],
            'items' => ['required', 'array', 'max:100'],
            'items.*' => ['array'],
            'items.*.product_id' => ['bail', 'required', 'integer', Rule::exists(Product::class, 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * A fixed discount is whole rupiah; a percentage may have two decimals.
     *
     * @return list<string>
     */
    private function discountValueRules(): array
    {
        return $this->input('discount_type') === DiscountType::Percentage->value
            ? ['numeric', 'decimal:0,2', 'min:0', 'max:100']
            : ['integer', 'min:0', 'max:999999999999999'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'customer_id' => __('customer'),
            'document_date' => __('document date'),
            'valid_until' => __('validity date'),
            'payment_term_days' => __('payment term (days)'),
            'discount_value' => __('discount value'),
            'apply_discount' => __('Discount'),
            'apply_vat' => __('VAT'),
            'apply_income_tax23' => __('Income Tax Art. 23'),
            'items' => __('items'),
            'items.*.product_id' => __('product'),
            'items.*.quantity' => __('quantity'),
            'items.*.unit_price' => __('unit price'),
            'items.*.notes' => __('notes'),
        ];
    }

    /**
     * Drop untouched rows and reindex so error keys match the rendered rows. A discount is only kept
     * when its checkbox is ticked.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items', []);

        if (is_array($items)) {
            $this->merge(['items' => array_values(array_filter($items, fn (mixed $item): bool => ! is_array($item)
                || array_filter($item, fn (mixed $value): bool => filled($value)) !== []))]);
        }

        // Only a well-formed "unchecked" clears the discount; anything else is left for validation.
        if (in_array($this->input('apply_discount'), [null, '', false, 0, '0'], true)) {
            $this->merge(['discount_type' => null, 'discount_value' => null]);
        }
    }
}

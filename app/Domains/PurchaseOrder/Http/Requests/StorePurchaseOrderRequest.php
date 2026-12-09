<?php

namespace App\Domains\PurchaseOrder\Http\Requests;

use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Enums\DiscountType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Types and limits only; domain rules are enforced by the actions on the same keys. Totals and
 * delivered or invoiced quantities are never read from the request.
 *
 * A BOM is posted with items[i][has_bom]=1 so that "every material removed" can be told apart from
 * "BOM not submitted".
 */
class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', PurchaseOrder::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['bail', 'required', 'integer', Rule::exists(Customer::class, 'id')],
            'document_date' => ['bail', 'required', 'date_format:Y-m-d'],
            ...$this->commonRules(),
        ];
    }

    /**
     * Rules shared with revisions.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function commonRules(): array
    {
        return [
            'customer_po_number' => ['nullable', 'string', 'max:100'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'payment_terms_note' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['nullable', 'string', Rule::enum(DiscountType::class)],
            'discount_value' => [
                'nullable', 'required_with:discount_type',
                ...($this->input('discount_type') === DiscountType::Percentage->value
                    ? ['numeric', 'decimal:0,2', 'min:0', 'max:100']
                    : ['integer', 'min:0', 'max:999999999999999']),
            ],
            'apply_discount' => ['nullable', 'boolean'],
            'apply_vat' => ['boolean'],
            'apply_income_tax23' => ['boolean'],
            'items' => ['required', 'array', 'max:100'],
            'items.*' => ['array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.product_id' => ['bail', 'required', 'integer', Rule::exists(Product::class, 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.sync_bom_to_master' => ['nullable', 'boolean'],
            'items.*.has_bom' => ['nullable', 'boolean'],
            'items.*.reload_bom' => ['nullable', 'boolean'],
            'items.*.materials' => ['nullable', 'array', 'max:200'],
            'items.*.materials.*' => ['array'],
            'items.*.materials.*.material_id' => ['bail', 'required', 'integer', Rule::exists(Material::class, 'id')],
            'items.*.materials.*.quantity_per_unit' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'],
            'items.*.materials.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'items.*.materials.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'customer_id' => __('customer'),
            'document_date' => __('document date'),
            'discount_value' => __('discount value'),
            'apply_discount' => __('Discount'),
            'apply_vat' => __('VAT'),
            'apply_income_tax23' => __('Income Tax Art. 23'),
            'items' => __('items'),
            'items.*.product_id' => __('product'),
            'items.*.quantity' => __('quantity'),
            'items.*.unit_price' => __('unit price'),
            'items.*.materials.*.material_id' => __('material'),
            'items.*.materials.*.quantity_per_unit' => __('quantity'),
            'items.*.materials.*.unit_price' => __('unit price'),
        ];
    }

    /**
     * Header and items ready for the actions.
     *
     * @return array<string, mixed>
     */
    public function orderData(): array
    {
        $data = $this->validated();
        $data['items'] = array_map(function (array $item): array {
            $item['materials'] = ($item['has_bom'] ?? false) ? array_values($item['materials'] ?? []) : null;

            return $item;
        }, array_values($data['items']));

        return $data;
    }

    /**
     * Drop untouched rows and reindex so error keys match the rendered rows.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items', []);

        if (is_array($items)) {
            $this->merge(['items' => array_values(array_map(function (mixed $item): mixed {
                if (is_array($item) && is_array($item['materials'] ?? null)) {
                    $item['materials'] = array_values(array_filter($item['materials'], fn (mixed $row): bool => ! is_array($row)
                        || array_filter($row, fn (mixed $value): bool => filled($value)) !== []));
                }

                return $item;
            }, array_filter($items, fn (mixed $item): bool => ! is_array($item) || filled($item['product_id'] ?? null) || filled($item['unit_price'] ?? null))))]);
        }

        // Only a well-formed "unchecked" clears the discount; anything else is left for validation.
        if (in_array($this->input('apply_discount'), [null, '', false, 0, '0'], true)) {
            $this->merge(['discount_type' => null, 'discount_value' => null]);
        }
    }
}

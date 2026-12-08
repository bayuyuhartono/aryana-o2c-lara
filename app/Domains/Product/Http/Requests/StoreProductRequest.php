<?php

namespace App\Domains\Product\Http\Requests;

use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * BOM rows are posted as items[i][material_id|quantity|notes]. Domain rules (duplicate or inactive
 * material) are enforced by SyncProductBom, which reports errors on the same keys.
 */
class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Product::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', $this->uniqueCodeRule()],
            'name' => ['required', 'string', 'max:255'],
            'specification' => ['nullable', 'string', 'max:5000'],
            'standard_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'items' => ['array', 'max:200'],
            'items.*.material_id' => ['required', 'integer', Rule::exists(Material::class, 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4', 'max:9999999999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('code'),
            'name' => __('product name'),
            'specification' => __('specification'),
            'standard_price' => __('standard selling price'),
            'items.*.material_id' => __('material'),
            'items.*.quantity' => __('quantity'),
            'items.*.notes' => __('notes'),
        ];
    }

    /**
     * @return array{code: string, name: string, specification: string|null, standard_price: int|string}
     */
    public function productAttributes(): array
    {
        return $this->safe()->only(['code', 'name', 'specification', 'standard_price']);
    }

    /**
     * @return list<array{material_id: int, quantity: string, notes: string|null}>
     */
    public function bomItems(): array
    {
        return array_map(fn (array $item): array => [
            'material_id' => (int) $item['material_id'],
            'quantity' => (string) $item['quantity'],
            'notes' => $item['notes'] ?? null,
        ], array_values($this->validated('items', [])));
    }

    /**
     * Upper-case the code, drop untouched BOM rows and reindex so error keys match the rendered rows.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }

        $items = collect((array) $this->input('items', []))
            ->reject(fn (mixed $item): bool => is_array($item) && collect($item)->every(fn (mixed $value): bool => blank($value)))
            ->values()
            ->all();

        $this->merge(['items' => $items]);
    }

    protected function uniqueCodeRule(): Unique
    {
        return Rule::unique(Product::class, 'code');
    }
}

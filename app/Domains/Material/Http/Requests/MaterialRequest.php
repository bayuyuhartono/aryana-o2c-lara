<?php

namespace App\Domains\Material\Http\Requests;

use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Models\Material;
use App\Domains\Shared\Support\UniqueCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fields shared by the create and edit forms. The price is deliberately not part of them.
 */
abstract class MaterialRequest extends FormRequest
{
    public const int MAX_PRICE = 999_999_999_999_999;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique(Material::class, 'code')->ignore($this->route('material'))],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', Rule::enum(MaterialUnit::class)],
            'stock' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('Code'),
            'name' => __('Name'),
            'unit' => __('Unit'),
            'stock' => __('Stock'),
            'latest_price' => __('Initial price'),
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => UniqueCode::normalize($this->input('code'))]);
        }
    }
}

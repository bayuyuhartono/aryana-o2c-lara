<?php

namespace App\Domains\Material\Http\Requests;

use App\Domains\Material\Models\Material;

class StoreMaterialRequest extends MaterialRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Material::class);
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'latest_price' => ['required', 'integer', 'min:0', 'max:'.self::MAX_PRICE],
        ];
    }
}

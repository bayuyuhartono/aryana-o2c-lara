<?php

namespace App\Domains\Product\Http\Requests;

use App\Domains\Product\Models\Product;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateProductRequest extends StoreProductRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    protected function uniqueCodeRule(): Unique
    {
        return Rule::unique(Product::class, 'code')->ignore($this->route('product'));
    }
}

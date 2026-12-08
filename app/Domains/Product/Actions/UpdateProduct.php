<?php

namespace App\Domains\Product\Actions;

use App\Domains\Product\Models\Product;
use App\Domains\Shared\Support\UniqueCode;
use Illuminate\Validation\ValidationException;

/**
 * Update product data. The BOM is changed separately through SyncProductBom.
 */
class UpdateProduct
{
    /**
     * @param  array{code?: string, name?: string, specification?: string|null, standard_price?: int|string, is_active?: bool}  $attributes
     *
     * @throws ValidationException when the code is taken by another product.
     */
    public function handle(Product $product, array $attributes): Product
    {
        if (array_key_exists('code', $attributes)) {
            UniqueCode::ensure(Product::class, $attributes['code'], $product);
        }

        $product->update($attributes);

        return $product;
    }
}

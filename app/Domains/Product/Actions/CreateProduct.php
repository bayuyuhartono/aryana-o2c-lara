<?php

namespace App\Domains\Product\Actions;

use App\Domains\Product\Models\Product;
use App\Domains\Shared\Support\UniqueCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateProduct
{
    public function __construct(private SyncProductBom $syncProductBom) {}

    /**
     * A product may be created without a BOM (empty $bomItems).
     *
     * @param  array{code: string, name: string, specification?: string|null, standard_price: int|string, is_active?: bool}  $attributes
     * @param  list<array{material_id: int, quantity: string, notes?: string|null}>  $bomItems
     *
     * @throws ValidationException when the code is already taken or the BOM is invalid.
     */
    public function handle(array $attributes, array $bomItems = [], ?User $actor = null): Product
    {
        UniqueCode::ensure(Product::class, $attributes['code']);

        return DB::transaction(function () use ($attributes, $bomItems, $actor): Product {
            $product = Product::query()->create($attributes);

            if ($bomItems !== []) {
                $this->syncProductBom->handle($product, $bomItems, $actor);
            }

            return $product;
        });
    }
}

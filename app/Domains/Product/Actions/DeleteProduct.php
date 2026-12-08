<?php

namespace App\Domains\Product\Actions;

use App\Domains\Product\Models\Product;
use App\Domains\Shared\Actions\DeleteUnusedRecord;
use App\Domains\Shared\Exceptions\RecordInUse;

class DeleteProduct
{
    public function __construct(private DeleteUnusedRecord $deleteUnusedRecord) {}

    /**
     * The product BOM is deleted as well (cascade).
     *
     * @throws RecordInUse when the product is still referenced by documents (FK restrict in later phases).
     */
    public function handle(Product $product): void
    {
        $this->deleteUnusedRecord->handle($product);
    }
}

<?php

namespace App\Domains\Product\Models;

use App\Domains\Material\Models\Material;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One BOM template line: material quantity per 1 product unit.
 *
 * @property int $product_id
 * @property int $material_id
 * @property string $quantity
 * @property string|null $notes
 */
#[Fillable(['product_id', 'material_id', 'quantity', 'notes'])]
class ProductBomItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Material is read-only from the Product domain; never modify it from here.
     *
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}

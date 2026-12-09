<?php

namespace App\Domains\Quotation\Models;

use App\Domains\Product\Models\Product;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quotation line. product_code and product_name are snapshots.
 *
 * @property int $product_id
 * @property string $product_code
 * @property string $product_name
 * @property int $quantity
 * @property int $unit_price
 * @property int $line_subtotal
 * @property string|null $notes
 * @property int $position
 */
#[Fillable(['product_id', 'product_code', 'product_name', 'quantity', 'unit_price', 'line_subtotal', 'notes', 'position'])]
class QuotationItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'line_subtotal' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

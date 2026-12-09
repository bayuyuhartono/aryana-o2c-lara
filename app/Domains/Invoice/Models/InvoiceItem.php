<?php

namespace App\Domains\Invoice\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One invoice line per delivery note line: quantity from the delivery note, price from the order.
 *
 * @property int $delivery_note_item_id
 * @property int $purchase_order_item_id
 * @property int $product_id
 * @property string $product_code
 * @property string $product_name
 * @property int $quantity
 * @property int $unit_price
 * @property int $line_total
 */
#[Fillable(['delivery_note_item_id', 'purchase_order_item_id', 'product_id', 'product_code', 'product_name', 'quantity', 'unit_price', 'line_total'])]
class InvoiceItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'integer', 'line_total' => 'integer'];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

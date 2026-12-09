<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Delivery note line. product_code and product_name are snapshots from the order line.
 *
 * @property int|null $purchase_order_item_id
 * @property int $product_id
 * @property string $product_code
 * @property string $product_name
 * @property int $quantity
 * @property string|null $notes
 */
#[Fillable(['purchase_order_item_id', 'product_id', 'product_code', 'product_name', 'quantity', 'notes'])]
class DeliveryNoteItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /**
     * @return BelongsTo<DeliveryNote, $this>
     */
    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

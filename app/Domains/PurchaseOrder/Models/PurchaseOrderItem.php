<?php

namespace App\Domains\PurchaseOrder\Models;

use App\Domains\Product\Models\Product;
use App\Domains\Shared\Support\Rupiah;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Order line. Its id stays the same across revisions. delivered_quantity and invoiced_quantity are
 * owned by this domain and refreshed from deliveries and invoices.
 *
 * @property int $product_id
 * @property int $quantity
 * @property int $unit_price
 * @property int $line_subtotal
 * @property bool $sync_bom_to_master
 * @property int $delivered_quantity
 * @property int $invoiced_quantity
 */
#[Fillable([
    'quotation_item_id', 'product_id', 'product_code', 'product_name', 'quantity', 'unit_price',
    'line_subtotal', 'notes', 'position', 'sync_bom_to_master', 'baseline_bom',
])]
class PurchaseOrderItem extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'delivered_quantity' => 0,
        'invoiced_quantity' => 0,
    ];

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
            'sync_bom_to_master' => 'boolean',
            'baseline_bom' => 'array',
            'delivered_quantity' => 'integer',
            'invoiced_quantity' => 'integer',
        ];
    }

    /**
     * A BOM as material id => quantity, comparable regardless of key order or decimal notation.
     *
     * @param  iterable<int|string, string|int>  $quantities
     * @return array<int, string>
     */
    public static function normalizeBom(iterable $quantities): array
    {
        $bom = [];

        foreach ($quantities as $materialId => $quantity) {
            $bom[(int) $materialId] = (string) BigDecimal::of((string) $quantity)->toScale(4);
        }

        ksort($bom);

        return $bom;
    }

    /**
     * @return array<int, string> this line's BOM
     */
    public function bom(): array
    {
        return self::normalizeBom($this->materials->pluck('quantity_per_unit', 'material_id'));
    }

    /**
     * Material cost of the whole line: quantity x sum of the material lines, each rounded to rupiah.
     */
    public function materialCost(): BigDecimal
    {
        $perUnit = $this->materials->reduce(
            fn (BigDecimal $total, PurchaseOrderItemMaterial $material): BigDecimal => $total->plus($material->costPerUnit()),
            Rupiah::zero(),
        );

        return $perUnit->multipliedBy($this->quantity);
    }

    /**
     * @return HasMany<PurchaseOrderItemMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(PurchaseOrderItemMaterial::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

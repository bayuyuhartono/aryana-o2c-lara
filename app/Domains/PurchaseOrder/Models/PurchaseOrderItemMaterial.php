<?php

namespace App\Domains\PurchaseOrder\Models;

use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Shared\Support\Rupiah;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * BOM snapshot of one order line. It never follows later master data changes.
 *
 * @property int $material_id
 * @property string $material_code
 * @property string $material_name
 * @property MaterialUnit $unit
 * @property string $quantity_per_unit
 * @property int $unit_price
 * @property string|null $notes
 */
#[Fillable(['material_id', 'material_code', 'material_name', 'unit', 'quantity_per_unit', 'unit_price', 'baseline_unit_price', 'notes'])]
class PurchaseOrderItemMaterial extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'unit' => MaterialUnit::class,
            'quantity_per_unit' => 'decimal:4',
            'unit_price' => 'integer',
            'baseline_unit_price' => 'integer',
        ];
    }

    public function costPerUnit(): BigDecimal
    {
        return Rupiah::of(BigDecimal::of($this->quantity_per_unit)->multipliedBy($this->unit_price));
    }
}

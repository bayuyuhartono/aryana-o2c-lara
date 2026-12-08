<?php

namespace App\Domains\Product\Models;

use App\Domains\Product\Data\BomLineWithPrice;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use Database\Factories\Product\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Product (trolley type) master data with a BOM template. The BOM changes only through SyncProductBom.
 *
 * @property string $code
 * @property string $name
 * @property string|null $specification
 * @property int $standard_price
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'specification', 'standard_price', 'is_active'])]
#[UseFactory(ProductFactory::class)]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'standard_price' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtoupper(trim($value)));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return HasMany<ProductBomItem, $this>
     */
    public function bomItems(): HasMany
    {
        return $this->hasMany(ProductBomItem::class);
    }

    /**
     * BOM template with the latest material prices (used by phase 4 to snapshot the BOM into a PO).
     *
     * @return Collection<int, BomLineWithPrice>
     */
    public function bomWithLatestPrices(): Collection
    {
        return $this->bomItems()
            ->with('material')
            ->orderBy('id')
            ->get()
            ->map(fn (ProductBomItem $bomItem): BomLineWithPrice => new BomLineWithPrice(
                material_id: $bomItem->material_id,
                code: $bomItem->material->code,
                name: $bomItem->material->name,
                unit: $bomItem->material->unit,
                quantity: $bomItem->quantity,
                latest_price: $bomItem->material->latest_price,
            ))
            ->values()
            ->toBase();
    }
}

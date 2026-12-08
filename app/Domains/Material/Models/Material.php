<?php

namespace App\Domains\Material\Models;

use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Support\AuditLog;
use Brick\Math\BigDecimal;
use Database\Factories\Material\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Material master data. latest_price is not fillable: change it only through UpdateMaterialPrice
 * so the price history is always recorded. stock is informational only (decision #11).
 *
 * @property string $code
 * @property string $name
 * @property MaterialUnit $unit
 * @property string|null $stock
 * @property-read string|null $formatted_stock
 * @property int $latest_price
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'unit', 'stock', 'is_active'])]
#[UseFactory(MaterialFactory::class)]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'latest_price' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => MaterialUnit::class,
            'stock' => 'decimal:4',
            'latest_price' => 'integer',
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
     * Stock for display: no trailing zeros, comma as the decimal separator.
     *
     * @return Attribute<string|null, never>
     */
    protected function formattedStock(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->stock === null
            ? null
            : str_replace('.', ',', (string) BigDecimal::of($this->stock)->strippedOfTrailingZeros()));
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
     * @return HasMany<MaterialPriceHistory, $this>
     */
    public function priceHistories(): HasMany
    {
        return $this->hasMany(MaterialPriceHistory::class);
    }

    protected function auditLogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(AuditLog::NAME)
            ->logOnly([...$this->getFillable(), 'latest_price'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

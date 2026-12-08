<?php

namespace App\Domains\Material\Models;

use App\Domains\Material\Enums\PriceChangeSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Material price history. Written only by CreateMaterial/UpdateMaterialPrice.
 *
 * @property int $material_id
 * @property int|null $old_price
 * @property int $new_price
 * @property PriceChangeSource $source
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $changed_by
 * @property Carbon $changed_at
 */
#[Fillable(['material_id', 'old_price', 'new_price', 'source', 'source_type', 'source_id', 'changed_by', 'changed_at'])]
class MaterialPriceHistory extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_price' => 'integer',
            'new_price' => 'integer',
            'source' => PriceChangeSource::class,
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * Source document of the price change (e.g. a PO in phase 4). Columns source_type/source_id.
     *
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo('reference', 'source_type', 'source_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

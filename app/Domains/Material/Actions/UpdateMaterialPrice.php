<?php

namespace App\Domains\Material\Actions;

use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Shared\Support\Rupiah;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The only way to change a material price: updates latest_price and writes one price history row
 * in a single transaction. Same price → no-op. Also used by phase 4 (source PO).
 */
class UpdateMaterialPrice
{
    /**
     * @throws ValidationException when the price is negative.
     */
    public function handle(
        Material $material,
        int|string $newPrice,
        PriceChangeSource $source,
        ?Model $reference = null,
        ?User $actor = null,
    ): Material {
        $newPrice = self::normalizePrice($newPrice);

        return DB::transaction(function () use ($material, $newPrice, $source, $reference, $actor): Material {
            // Compare and record against the locked row: the caller's instance may be stale.
            $lockedMaterial = Material::query()->lockForUpdate()->findOrFail($material->getKey());
            $oldPrice = $lockedMaterial->latest_price;

            if ($newPrice !== $oldPrice) {
                $lockedMaterial->forceFill(['latest_price' => $newPrice])->save();
                self::recordHistory($lockedMaterial, $oldPrice, $newPrice, $source, $reference, $actor);
            }

            return $material->setRawAttributes($lockedMaterial->getAttributes(), true);
        });
    }

    /**
     * @throws ValidationException
     */
    public static function normalizePrice(int|string $price): int
    {
        $rupiah = Rupiah::of($price)->toInt();

        Validator::make(['latest_price' => $rupiah], ['latest_price' => ['integer', 'min:0']])->validate();

        return $rupiah;
    }

    /**
     * @internal used by CreateMaterial (source Initial) and this action.
     */
    public static function recordHistory(
        Material $material,
        ?int $oldPrice,
        int $newPrice,
        PriceChangeSource $source,
        ?Model $reference = null,
        ?User $actor = null,
    ): void {
        $material->priceHistories()->create([
            'old_price' => $oldPrice,
            'new_price' => $newPrice,
            'source' => $source,
            'source_type' => $reference?->getMorphClass(),
            'source_id' => $reference?->getKey(),
            'changed_by' => ($actor ?? auth()->user())?->getKey(),
            'changed_at' => now(),
        ]);
    }
}

<?php

namespace App\Domains\Material\Actions;

use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Shared\Support\UniqueCode;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateMaterial
{
    /**
     * @param  array{code: string, name: string, unit: string|MaterialUnit, stock?: string|null, latest_price: int|string, is_active?: bool}  $attributes
     *
     * @throws ValidationException when the code is already taken or the price is negative.
     */
    public function handle(array $attributes, ?User $actor = null): Material
    {
        UniqueCode::ensure(Material::class, $attributes['code']);
        $initialPrice = UpdateMaterialPrice::normalizePrice($attributes['latest_price'] ?? 0);

        return DB::transaction(function () use ($attributes, $initialPrice, $actor): Material {
            $material = new Material(Arr::except($attributes, ['latest_price']));
            $material->forceFill(['latest_price' => $initialPrice])->save();

            UpdateMaterialPrice::recordHistory($material, null, $initialPrice, PriceChangeSource::Initial, actor: $actor);

            return $material;
        });
    }
}

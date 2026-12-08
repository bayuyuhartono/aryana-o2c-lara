<?php

namespace App\Domains\Material\Actions;

use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Models\Material;
use App\Domains\Shared\Support\UniqueCode;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Update material data. The price is NOT changed here (use UpdateMaterialPrice); latest_price is ignored.
 */
class UpdateMaterial
{
    /**
     * @param  array{code?: string, name?: string, unit?: string|MaterialUnit, stock?: string|null, is_active?: bool}  $attributes
     *
     * @throws ValidationException when the code is taken by another material.
     */
    public function handle(Material $material, array $attributes): Material
    {
        if (array_key_exists('code', $attributes)) {
            UniqueCode::ensure(Material::class, $attributes['code'], $material);
        }

        $material->update(Arr::except($attributes, ['latest_price']));

        return $material;
    }
}

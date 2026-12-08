<?php

namespace App\Domains\Material\Http\Controllers;

use App\Domains\Material\Actions\UpdateMaterialPrice;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Http\Requests\UpdateMaterialPriceRequest;
use App\Domains\Material\Models\Material;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class MaterialPriceController extends Controller
{
    public function update(UpdateMaterialPriceRequest $request, Material $material, UpdateMaterialPrice $updateMaterialPrice): RedirectResponse
    {
        $newPrice = $request->integer('new_price');
        $isUnchanged = $newPrice === $material->latest_price;

        $updateMaterialPrice->handle($material, $newPrice, PriceChangeSource::Manual, actor: $request->user());

        return redirect()->route('materials.show', $material)
            ->with('success', $isUnchanged ? __('The price is unchanged.') : __('The price has been updated.'));
    }
}

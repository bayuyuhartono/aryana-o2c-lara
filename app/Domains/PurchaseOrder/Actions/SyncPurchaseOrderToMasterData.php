<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\Material\Actions\UpdateMaterialPrice;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Actions\SyncProductBom;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItemMaterial;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Push what the user changed on ticked lines to the master data: prices that differ from their
 * baseline and BOMs that differ from the template they were pulled from. Called directly (an
 * approved architecture exception) inside the issue or revision transaction, by users with
 * material.sync_master only. An empty BOM is never pushed. Synced values become the new baseline.
 */
class SyncPurchaseOrderToMasterData
{
    public function __construct(
        private UpdateMaterialPrice $updateMaterialPrice,
        private SyncProductBom $syncProductBom,
        private WritePurchaseOrderItems $writeItems,
    ) {}

    /**
     * @throws ValidationException when changed lines disagree, or a template changed since it was pulled.
     */
    public function handle(PurchaseOrder $purchaseOrder, User $actor): void
    {
        if (! $actor->can('material.sync_master')) {
            return;
        }

        $items = $purchaseOrder->items()->with(['materials', 'product'])->get()->values();
        $prices = [];
        $priceRows = [];
        $boms = [];
        $bomItems = [];
        $errors = [];

        foreach ($items as $index => $item) {
            if (! $item->sync_bom_to_master || $item->materials->isEmpty()) {
                continue;
            }

            $key = "items.{$index}.sync_bom_to_master";

            foreach ($item->materials as $material) {
                if ($material->baseline_unit_price === null || $material->unit_price === $material->baseline_unit_price) {
                    continue;
                }

                if (isset($prices[$material->material_id]) && $prices[$material->material_id] !== $material->unit_price) {
                    $errors[$key] = __('Lines saved to master data disagree on a product BOM or material price.');
                }

                $prices[$material->material_id] = $material->unit_price;
                $priceRows[] = $material;
            }

            if ($item->bom() === PurchaseOrderItem::normalizeBom($item->baseline_bom ?? [])) {
                continue;
            }

            if ($this->writeItems->templateBom($item->product) !== PurchaseOrderItem::normalizeBom($item->baseline_bom ?? [])) {
                $errors[$key] = __('The product BOM template changed since this order was prepared. Reload the BOM from the template or untick the sync box.');
            }

            $boms[$item->product_id] ??= $item;
        }

        // Once a product BOM is going to be written, every ticked line of that product must agree
        // with it, including lines whose own BOM was left untouched.
        foreach ($items as $index => $item) {
            if (! $item->sync_bom_to_master || ! isset($boms[$item->product_id])) {
                continue;
            }

            if ($item->bom() !== $boms[$item->product_id]->bom()) {
                $errors["items.{$index}.sync_bom_to_master"] = __('Lines saved to master data disagree on a product BOM or material price.');
            }

            $bomItems[] = $item;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach (Material::query()->whereKey(array_keys($prices))->orderBy('id')->get() as $material) {
            $this->updateMaterialPrice->handle($material, $prices[$material->id], PriceChangeSource::PurchaseOrder, $purchaseOrder, $actor);
        }

        foreach ($boms as $item) {
            $this->syncProductBom->handle($item->product, $item->materials->map(fn (PurchaseOrderItemMaterial $material): array => [
                'material_id' => $material->material_id,
                'quantity' => $material->quantity_per_unit,
                'notes' => $material->notes,
            ])->all(), $actor);
        }

        foreach ($priceRows as $row) {
            $row->update(['baseline_unit_price' => $row->unit_price]);
        }

        foreach ($bomItems as $item) {
            $item->update(['baseline_bom' => $item->bom()]);
        }
    }
}

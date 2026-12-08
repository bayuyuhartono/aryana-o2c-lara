<?php

namespace App\Domains\Product\Actions;

use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use App\Domains\Product\Models\ProductBomItem;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replace the whole product BOM template. Also used by phase 4 when syncing a BOM from a PO.
 *
 * Rules: no duplicate materials, materials must exist, newly added materials must be active
 * (lines already in the BOM stay editable after their material is deactivated), quantity > 0 with at most 4 decimals.
 * Changes are written to the audit log (event bom_updated) with the old and new BOM.
 */
class SyncProductBom
{
    public const int QUANTITY_SCALE = 4;

    /** decimal(14,4) → at most 10 digits before the decimal point. */
    public const int QUANTITY_INTEGER_DIGITS = 10;

    /**
     * @param  list<array{material_id: int, quantity: string, notes?: string|null}>  $items
     *
     * @throws ValidationException with errors on items.{index}.material_id / items.{index}.quantity.
     */
    public function handle(Product $product, array $items, ?User $actor = null): Product
    {
        $normalizedItems = $this->validatedItems($product, array_values($items));

        return DB::transaction(function () use ($product, $normalizedItems, $actor): Product {
            $oldBom = $this->bomSnapshot($product);

            $product->bomItems()->delete();
            $product->bomItems()->createMany($normalizedItems);

            $newBom = $this->bomSnapshot($product);

            if ($oldBom !== $newBom) {
                $logger = activity(AuditLog::NAME)
                    ->performedOn($product)
                    ->event('bom_updated')
                    ->withChanges(['old' => ['bom' => $oldBom], 'attributes' => ['bom' => $newBom]]);

                if ($actor !== null) {
                    $logger->causedBy($actor);
                }

                $logger->log("Product {$product->code} BOM updated");
            }

            $product->unsetRelation('bomItems');

            return $product;
        });
    }

    /**
     * @param  list<array{material_id: int, quantity: string, notes?: string|null}>  $items
     * @return list<array{material_id: int, quantity: string, notes: string|null}>
     *
     * @throws ValidationException
     */
    private function validatedItems(Product $product, array $items): array
    {
        $errors = [];
        $currentMaterialIds = $product->bomItems()->pluck('material_id')->flip();
        $materialIds = array_map(fn (array $item): int => (int) $item['material_id'], $items);
        $materials = Material::query()->whereKey($materialIds)->get(['id', 'is_active'])->keyBy('id');
        $seenMaterialIds = [];
        $normalizedItems = [];

        foreach ($items as $index => $item) {
            $materialId = (int) $item['material_id'];
            $material = $materials->get($materialId);

            if ($material === null) {
                $errors["items.{$index}.material_id"] = __('The material was not found.');
            } elseif (! $material->is_active && ! $currentMaterialIds->has($materialId)) {
                $errors["items.{$index}.material_id"] = __('An inactive material cannot be used in a BOM.');
            } elseif (isset($seenMaterialIds[$materialId])) {
                $errors["items.{$index}.material_id"] = __('A material may only appear once in a BOM.');
            }

            $seenMaterialIds[$materialId] = true;
            $quantity = $this->parseQuantity((string) $item['quantity']);

            if ($quantity === null) {
                $errors["items.{$index}.quantity"] = __('The quantity must be greater than 0 with at most 4 decimal places.');
            }

            $normalizedItems[] = [
                'material_id' => $materialId,
                'quantity' => (string) $quantity,
                'notes' => filled($item['notes'] ?? null) ? $item['notes'] : null,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalizedItems;
    }

    private function parseQuantity(string $quantity): ?BigDecimal
    {
        try {
            $decimal = BigDecimal::of(trim($quantity));
        } catch (MathException) {
            return null;
        }

        $hasTooManyDecimals = $decimal->strippedOfTrailingZeros()->getScale() > self::QUANTITY_SCALE;
        $exceedsColumn = strlen((string) $decimal->getIntegralPart()) > self::QUANTITY_INTEGER_DIGITS;

        if (! $decimal->isPositive() || $hasTooManyDecimals || $exceedsColumn) {
            return null;
        }

        return $decimal->toScale(self::QUANTITY_SCALE);
    }

    /**
     * @return list<array{material_id: int, material_code: string, quantity: string, notes: string|null}>
     */
    private function bomSnapshot(Product $product): array
    {
        return $product->bomItems()
            ->with('material:id,code')
            ->orderBy('material_id')
            ->get()
            ->map(fn (ProductBomItem $bomItem): array => [
                'material_id' => $bomItem->material_id,
                'material_code' => $bomItem->material->code,
                'quantity' => $bomItem->quantity,
                'notes' => $bomItem->notes,
            ])
            ->all();
    }
}

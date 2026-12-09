<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\Material\Models\Material;
use App\Domains\Product\Data\BomLineWithPrice;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItemMaterial;
use App\Domains\Shared\Support\DocumentCalculator;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Create, update in place and remove order lines with their BOM. Call it inside a transaction.
 *
 * Item input: id (existing line), product_id, quantity, unit_price, notes, sync_bom_to_master and
 * materials (list of material_id, quantity_per_unit, unit_price, notes). A null or missing
 * "materials" keeps the current BOM, or pulls the product template for a new line.
 *
 * Baselines record the master values when a line or material was pulled; master data sync compares
 * against them. "reload_bom" (the "reload from template" button) takes new baselines.
 *
 * Only users with material.sync_master can set sync_bom_to_master, and only users with
 * purchase_order.update can change a BOM.
 */
class WritePurchaseOrderItems
{
    private const int MAX_QUANTITY_DIGITS = 10;

    public function __construct(private DocumentCalculator $calculator) {}

    /**
     * @param  list<array<string, mixed>>  $items
     *
     * @throws ValidationException with errors on items.{i}.*
     */
    public function handle(PurchaseOrder $purchaseOrder, array $items, User $actor): void
    {
        $items = array_values($items);

        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one item.')]);
        }

        $existing = $purchaseOrder->items()->with('materials')->get()->keyBy('id');
        $products = Product::query()->whereKey(array_column($items, 'product_id'))->get()->keyBy('id');
        $canSync = $actor->can('material.sync_master');
        $canEditBom = $actor->can('purchase_order.update');
        $errors = [];
        $prepared = [];
        $seenIds = [];

        foreach ($items as $index => $item) {
            $id = filled($item['id'] ?? null) ? (int) $item['id'] : null;
            $current = $id === null ? null : $existing->get($id);

            if ($id !== null && ($current === null || isset($seenIds[$id]))) {
                $errors["items.{$index}.product_id"] = __('This line does not belong to the order.');

                continue;
            }

            $seenIds[$id ?? "new-{$index}"] = true;
            $product = $products->get((int) $item['product_id']);
            $sameProduct = $current !== null && $product !== null && $current->product_id === $product->id;

            if ($product === null || (! $product->is_active && ! $sameProduct)) {
                $errors["items.{$index}.product_id"] = __('Choose an active product.');

                continue;
            }

            if ((int) $item['quantity'] < 1) {
                $errors["items.{$index}.quantity"] = __('The quantity must be at least 1.');
            }

            if ((int) $item['unit_price'] < 0) {
                $errors["items.{$index}.unit_price"] = __('The unit price may not be negative.');
            }

            $materials = $canEditBom ? ($item['materials'] ?? null) : null;
            $reload = $canEditBom && (bool) ($item['reload_bom'] ?? false);
            // Where an existing line keeps its baselines.
            $keeps = $sameProduct && ! $reload ? $current : null;

            $prepared[] = [
                'current' => $current,
                'product' => $product,
                'attributes' => [
                    'product_id' => $product->id,
                    'product_code' => $sameProduct ? $current->product_code : $product->code,
                    'product_name' => $sameProduct ? $current->product_name : $product->name,
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (int) $item['unit_price'],
                    'line_subtotal' => $this->calculator->lineSubtotal((int) $item['quantity'], (int) $item['unit_price'])->toInt(),
                    'notes' => filled($item['notes'] ?? null) ? $item['notes'] : null,
                    'position' => $index + 1,
                    'sync_bom_to_master' => $canSync && (bool) ($item['sync_bom_to_master'] ?? false),
                    ...($keeps === null ? ['baseline_bom' => $this->templateBom($product)] : []),
                ],
                'materials' => match (true) {
                    is_array($materials) => $this->materialRows($index, array_values($materials), $product, $sameProduct ? $current : null, $keeps, $errors),
                    $keeps !== null => null,
                    default => $this->templateRows($product),
                },
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $keptIds = array_filter(array_map(fn (array $row): ?int => $row['current']?->id, $prepared));
        $existing->except($keptIds)->each->delete();

        foreach ($prepared as $row) {
            $item = $row['current'] ?? $purchaseOrder->items()->make();
            $item->fill($row['attributes'])->save();

            if ($row['materials'] !== null) {
                $item->materials()->delete();
                $item->materials()->createMany($row['materials']);
            }
        }

        $purchaseOrder->unsetRelation('items');
    }

    /**
     * @return array<int, string>
     */
    public function templateBom(Product $product): array
    {
        return PurchaseOrderItem::normalizeBom($product->bomItems()->pluck('quantity', 'material_id'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function templateRows(Product $product): array
    {
        return $product->bomWithLatestPrices()->map(fn (BomLineWithPrice $line): array => [
            'material_id' => $line->material_id,
            'material_code' => $line->code,
            'material_name' => $line->name,
            'unit' => $line->unit,
            'quantity_per_unit' => $line->quantity,
            'unit_price' => $line->latest_price,
            'baseline_unit_price' => $line->latest_price,
            'notes' => null,
        ])->all();
    }

    /**
     * Inactive materials may stay (already on the line or in the product template) but not be added.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $errors
     * @return list<array<string, mixed>>
     */
    private function materialRows(int $itemIndex, array $rows, Product $product, ?PurchaseOrderItem $current, ?PurchaseOrderItem $keeps, array &$errors): array
    {
        /** @var Collection<int, PurchaseOrderItemMaterial> $snapshots */
        $snapshots = $current?->materials->keyBy('material_id') ?? collect();
        $materials = Material::query()->whereKey(array_column($rows, 'material_id'))->get()->keyBy('id');
        $allowedInactive = $snapshots->keys()->merge($product->bomItems()->pluck('material_id'))->flip();
        $seen = [];
        $result = [];

        foreach ($rows as $index => $row) {
            $key = "items.{$itemIndex}.materials.{$index}";
            $material = $materials->get((int) $row['material_id']);

            if ($material === null || (! $material->is_active && ! $allowedInactive->has($material->id))) {
                $errors["{$key}.material_id"] = __('An inactive material cannot be added.');

                continue;
            }

            if (isset($seen[$material->id])) {
                $errors["{$key}.material_id"] = __('A material may only appear once in a BOM.');

                continue;
            }

            $seen[$material->id] = true;
            $quantity = $this->parseQuantity((string) $row['quantity_per_unit']);

            if ($quantity === null) {
                $errors["{$key}.quantity_per_unit"] = __('The quantity must be greater than 0 with at most 4 decimal places.');
            }

            if ((int) $row['unit_price'] < 0) {
                $errors["{$key}.unit_price"] = __('The unit price may not be negative.');
            }

            $snapshot = $snapshots->get($material->id);
            $kept = $keeps?->materials->firstWhere('material_id', $material->id);

            $result[] = [
                'material_id' => $material->id,
                'material_code' => $snapshot?->material_code ?? $material->code,
                'material_name' => $snapshot?->material_name ?? $material->name,
                'unit' => $snapshot?->unit ?? $material->unit,
                'quantity_per_unit' => (string) $quantity,
                'unit_price' => (int) $row['unit_price'],
                'baseline_unit_price' => $kept === null ? $material->latest_price : $kept->baseline_unit_price,
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            ];
        }

        return $result;
    }

    private function parseQuantity(string $quantity): ?BigDecimal
    {
        try {
            $decimal = BigDecimal::of(trim($quantity));
        } catch (MathException) {
            return null;
        }

        if (! $decimal->isPositive()
            || $decimal->strippedOfTrailingZeros()->getScale() > 4
            || strlen((string) $decimal->getIntegralPart()) > self::MAX_QUANTITY_DIGITS) {
            return null;
        }

        return $decimal->toScale(4);
    }
}

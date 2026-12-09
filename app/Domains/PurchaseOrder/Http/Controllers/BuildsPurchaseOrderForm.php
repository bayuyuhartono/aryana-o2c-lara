<?php

namespace App\Domains\PurchaseOrder\Http\Controllers;

use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Data\BomLineWithPrice;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItemMaterial;
use App\Domains\Shared\Enums\DiscountType;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

trait BuildsPurchaseOrderForm
{
    /**
     * Active records plus the ones already on the order. Product BOM templates are embedded in the
     * page so choosing a product needs no extra request.
     *
     * @return array<string, mixed>
     */
    protected function formData(PurchaseOrder $purchaseOrder, User $user): array
    {
        $items = $purchaseOrder->exists ? $purchaseOrder->items()->with('materials')->get() : collect();
        $products = Product::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $items->pluck('product_id')))
            ->orderBy('code')
            ->get();
        $templates = $products->mapWithKeys(fn (Product $product): array => [
            $product->id => $product->bomWithLatestPrices()->map(fn (BomLineWithPrice $line): array => [
                'material_id' => $line->material_id,
                'quantity_per_unit' => $this->plainDecimal($line->quantity),
                'unit_price' => $line->latest_price,
            ])->all(),
        ]);
        $usedMaterialIds = $items->flatMap->materials->pluck('material_id')
            ->merge(collect($templates)->flatten(1)->pluck('material_id'))
            ->unique();

        return [
            'purchaseOrder' => $purchaseOrder,
            'customers' => Customer::query()
                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $purchaseOrder->customer_id))
                ->orderBy('company_name')
                ->get(['id', 'code', 'company_name', 'is_active']),
            'products' => $products,
            'templates' => $templates,
            'materials' => Material::query()
                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $usedMaterialIds))
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'unit', 'latest_price', 'is_active']),
            'itemRows' => $items->map(fn (PurchaseOrderItem $item): array => [
                ...$item->only(['id', 'product_id', 'quantity', 'unit_price', 'notes', 'sync_bom_to_master', 'delivered_quantity', 'invoiced_quantity']),
                'materials' => $item->materials->map(fn (PurchaseOrderItemMaterial $material): array => [
                    'material_id' => $material->material_id,
                    'quantity_per_unit' => $this->plainDecimal($material->quantity_per_unit),
                    'unit_price' => $material->unit_price,
                    'notes' => $material->notes,
                ])->all(),
            ])->all(),
            'canSync' => $user->can('material.sync_master'),
            'discountTypes' => DiscountType::cases(),
        ];
    }

    private function plainDecimal(string $value): string
    {
        return (string) BigDecimal::of($value)->strippedOfTrailingZeros();
    }
}

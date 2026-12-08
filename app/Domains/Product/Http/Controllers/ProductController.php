<?php

namespace App\Domains\Product\Http\Controllers;

use App\Domains\Material\Models\Material;
use App\Domains\Product\Actions\CreateProduct;
use App\Domains\Product\Actions\DeleteProduct;
use App\Domains\Product\Actions\SyncProductBom;
use App\Domains\Product\Actions\UpdateProduct;
use App\Domains\Product\Data\BomLineWithPrice;
use App\Domains\Product\Http\Requests\StoreProductRequest;
use App\Domains\Product\Http\Requests\UpdateProductRequest;
use App\Domains\Product\Models\Product;
use App\Domains\Product\Models\ProductBomItem;
use App\Domains\Shared\Exceptions\RecordInUse;
use App\Domains\Shared\Support\Rupiah;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $status = is_string($request->query('status')) ? $request->query('status') : '';

        $products = Product::query()
            ->withCount('bomItems')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('code', "%{$search}%")
                ->orWhereLike('name', "%{$search}%")))
            ->when(in_array($status, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('product.index', compact('products', 'search', 'status'));
    }

    public function create(): View
    {
        return view('product.create', [
            'materials' => $this->selectableMaterials(),
            'bomRows' => [],
        ]);
    }

    public function store(StoreProductRequest $request, CreateProduct $createProduct): RedirectResponse
    {
        $product = $createProduct->handle($request->productAttributes(), $request->bomItems(), $request->user());

        return redirect()->route('products.show', $product)
            ->with('success', __('Product :name has been created.', ['name' => $product->name]));
    }

    /**
     * Line subtotals are rounded to whole rupiah and the estimated cost per unit is their sum.
     */
    public function show(Product $product): View
    {
        $lines = $product->bomWithLatestPrices()->map(fn (BomLineWithPrice $line): array => [
            'line' => $line,
            'subtotal' => Rupiah::of(BigDecimal::of($line->quantity)->multipliedBy($line->latest_price)),
        ]);

        return view('product.show', [
            'product' => $product,
            'lines' => $lines,
            'hasInactiveMaterial' => $product->bomItems()
                ->whereHas('material', fn (Builder $query) => $query->where('is_active', false))
                ->exists(),
            'estimatedCost' => $lines->reduce(
                fn (BigDecimal $total, array $row): BigDecimal => $total->plus($row['subtotal']),
                Rupiah::zero(),
            ),
        ]);
    }

    public function edit(Product $product): View
    {
        $bomItems = $product->bomItems()->orderBy('id')->get();

        return view('product.edit', [
            'product' => $product,
            'materials' => $this->selectableMaterials($bomItems->pluck('material_id')->all()),
            'bomRows' => $bomItems->map(fn (ProductBomItem $item): array => [
                'material_id' => $item->material_id,
                'quantity' => (string) BigDecimal::of($item->quantity)->strippedOfTrailingZeros(),
                'notes' => $item->notes,
            ])->all(),
        ]);
    }

    public function update(
        UpdateProductRequest $request,
        Product $product,
        UpdateProduct $updateProduct,
        SyncProductBom $syncProductBom,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $product, $updateProduct, $syncProductBom): void {
            $updateProduct->handle($product, $request->productAttributes());
            $syncProductBom->handle($product, $request->bomItems(), $request->user());
        });

        return redirect()->route('products.show', $product)
            ->with('success', __('Product :name has been updated.', ['name' => $product->name]));
    }

    public function destroy(Product $product, DeleteProduct $deleteProduct): RedirectResponse
    {
        try {
            $deleteProduct->handle($product);
        } catch (RecordInUse $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('products.index')
            ->with('success', __('Product :name has been deleted.', ['name' => $product->name]));
    }

    /**
     * Active materials, plus materials already on this BOM so a row whose material was
     * deactivated later keeps its selection.
     *
     * @param  list<int>  $usedMaterialIds
     * @return Collection<int, Material>
     */
    private function selectableMaterials(array $usedMaterialIds = []): Collection
    {
        return Material::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $usedMaterialIds))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'unit', 'is_active']);
    }
}

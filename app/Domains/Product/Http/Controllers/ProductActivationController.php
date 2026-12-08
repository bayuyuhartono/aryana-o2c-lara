<?php

namespace App\Domains\Product\Http\Controllers;

use App\Domains\Product\Actions\UpdateProduct;
use App\Domains\Product\Models\Product;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class ProductActivationController extends Controller
{
    public function __construct(private UpdateProduct $updateProduct) {}

    public function activate(Product $product): RedirectResponse
    {
        $this->updateProduct->handle($product, ['is_active' => true]);

        return back()->with('success', __('Product :name has been activated.', ['name' => $product->name]));
    }

    public function deactivate(Product $product): RedirectResponse
    {
        $this->updateProduct->handle($product, ['is_active' => false]);

        return back()->with('success', __('Product :name has been deactivated.', ['name' => $product->name]));
    }
}

<?php

use App\Domains\Product\Http\Controllers\ProductActivationController;
use App\Domains\Product\Http\Controllers\ProductController;
use App\Domains\Product\Models\Product;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    // Store and update are authorized by their form requests.
    Route::get('products', [ProductController::class, 'index'])->name('products.index')->can('viewAny', Product::class);
    Route::get('products/create', [ProductController::class, 'create'])->name('products.create')->can('create', Product::class);
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show')->can('view', 'product');
    Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit')->can('update', 'product');
    Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy')->can('delete', 'product');

    Route::patch('products/{product}/activate', [ProductActivationController::class, 'activate'])
        ->name('products.activate')->can('update', 'product');
    Route::patch('products/{product}/deactivate', [ProductActivationController::class, 'deactivate'])
        ->name('products.deactivate')->can('update', 'product');
});

<?php

use App\Domains\Material\Http\Controllers\MaterialActivationController;
use App\Domains\Material\Http\Controllers\MaterialController;
use App\Domains\Material\Http\Controllers\MaterialPriceController;
use App\Domains\Material\Models\Material;
use Illuminate\Support\Facades\Route;

// Store, update and price changes are authorized by their form requests.
Route::middleware('auth')->group(function (): void {
    Route::get('materials', [MaterialController::class, 'index'])->name('materials.index')->can('viewAny', Material::class);
    Route::get('materials/create', [MaterialController::class, 'create'])->name('materials.create')->can('create', Material::class);
    Route::post('materials', [MaterialController::class, 'store'])->name('materials.store');
    Route::get('materials/{material}', [MaterialController::class, 'show'])->name('materials.show')->can('view', 'material');
    Route::get('materials/{material}/edit', [MaterialController::class, 'edit'])->name('materials.edit')->can('update', 'material');
    Route::put('materials/{material}', [MaterialController::class, 'update'])->name('materials.update');
    Route::delete('materials/{material}', [MaterialController::class, 'destroy'])->name('materials.destroy')->can('delete', 'material');

    Route::put('materials/{material}/price', [MaterialPriceController::class, 'update'])->name('materials.price.update');

    Route::patch('materials/{material}/activate', [MaterialActivationController::class, 'activate'])
        ->name('materials.activate')->can('update', 'material');
    Route::patch('materials/{material}/deactivate', [MaterialActivationController::class, 'deactivate'])
        ->name('materials.deactivate')->can('update', 'material');
});

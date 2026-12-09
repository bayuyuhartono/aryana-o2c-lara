<?php

use App\Domains\PurchaseOrder\Http\Controllers\PurchaseOrderController;
use App\Domains\PurchaseOrder\Http\Controllers\PurchaseOrderRevisionController;
use App\Domains\PurchaseOrder\Http\Controllers\QuotationPurchaseOrderController;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use Illuminate\Support\Facades\Route;

// Store, update and revise are authorized by their form requests.
Route::middleware('auth')->group(function (): void {
    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index')->can('viewAny', PurchaseOrder::class);
    Route::get('purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create')->can('create', PurchaseOrder::class);
    Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
    Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show')->can('view', 'purchaseOrder');
    Route::get('purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit')->can('update', 'purchaseOrder');
    Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
    Route::delete('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])->name('purchase-orders.destroy')->can('delete', 'purchaseOrder');
    Route::post('purchase-orders/{purchaseOrder}/issue', [PurchaseOrderController::class, 'issue'])->name('purchase-orders.issue')->can('update', 'purchaseOrder');
    Route::post('purchase-orders/{purchaseOrder}/void', [PurchaseOrderController::class, 'void'])->name('purchase-orders.void')->can('void', 'purchaseOrder');

    Route::get('purchase-orders/{purchaseOrder}/revise', [PurchaseOrderRevisionController::class, 'create'])->name('purchase-orders.revise')->can('update', 'purchaseOrder');
    Route::post('purchase-orders/{purchaseOrder}/revisions', [PurchaseOrderRevisionController::class, 'store'])->name('purchase-orders.revisions.store');
    Route::get('purchase-orders/{purchaseOrder}/revisions/{revision}', [PurchaseOrderRevisionController::class, 'show'])
        ->name('purchase-orders.revisions.show')->can('view', 'purchaseOrder')->scopeBindings();

    // Owned by this domain so the quotation domain never reads purchase order tables.
    Route::post('quotations/{quotation}/purchase-order', [QuotationPurchaseOrderController::class, 'store'])
        ->name('quotations.purchase-order.store')->can('create', PurchaseOrder::class)->can('view', 'quotation');
    Route::get('quotations/{quotation}/purchase-order', [QuotationPurchaseOrderController::class, 'show'])
        ->name('quotations.purchase-order.show')->can('viewAny', PurchaseOrder::class);
});

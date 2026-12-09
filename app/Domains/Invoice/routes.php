<?php

use App\Domains\Invoice\Http\Controllers\InvoiceController;
use App\Domains\Invoice\Http\Controllers\InvoicePrintController;
use App\Domains\Invoice\Models\Invoice;
use Illuminate\Support\Facades\Route;

// Store and update are authorized by their form requests.
Route::middleware('auth')->group(function (): void {
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index')->can('viewAny', Invoice::class);
    Route::get('purchase-orders/{purchaseOrder}/invoices/create', [InvoiceController::class, 'create'])
        ->name('invoices.create')->can('create', Invoice::class)->can('view', 'purchaseOrder');
    Route::post('purchase-orders/{purchaseOrder}/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show')->can('view', 'invoice');
    Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit')->can('update', 'invoice');
    Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy')->can('delete', 'invoice');
    Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue')->can('update', 'invoice');
    Route::get('invoices/{invoice}/print', InvoicePrintController::class)->name('invoices.print')->can('print', 'invoice');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void')->can('void', 'invoice');
});

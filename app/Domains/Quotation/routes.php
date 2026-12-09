<?php

use App\Domains\Quotation\Http\Controllers\QuotationController;
use App\Domains\Quotation\Http\Controllers\QuotationStatusController;
use App\Domains\Quotation\Models\Quotation;
use Illuminate\Support\Facades\Route;

// Store and update are authorized by their form request.
Route::middleware('auth')->group(function (): void {
    Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index')->can('viewAny', Quotation::class);
    Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create')->can('create', Quotation::class);
    Route::post('quotations', [QuotationController::class, 'store'])->name('quotations.store');
    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show')->can('view', 'quotation');
    Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit')->can('update', 'quotation');
    Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
    Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy')->can('delete', 'quotation');

    Route::post('quotations/{quotation}/send', [QuotationStatusController::class, 'send'])->name('quotations.send')->can('send', 'quotation');
    Route::post('quotations/{quotation}/approve', [QuotationStatusController::class, 'approve'])->name('quotations.approve')->can('approve', 'quotation');
    Route::post('quotations/{quotation}/reject', [QuotationStatusController::class, 'reject'])->name('quotations.reject')->can('approve', 'quotation');
    Route::post('quotations/{quotation}/void', [QuotationStatusController::class, 'void'])->name('quotations.void')->can('approve', 'quotation');
    Route::post('quotations/{quotation}/duplicate', [QuotationStatusController::class, 'duplicate'])
        ->name('quotations.duplicate')->can('create', Quotation::class)->can('view', 'quotation');
});

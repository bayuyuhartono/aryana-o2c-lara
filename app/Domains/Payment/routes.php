<?php

use App\Domains\Payment\Http\Controllers\PaymentController;
use App\Domains\Payment\Http\Controllers\ReceiptPrintController;
use App\Domains\Payment\Models\Payment;
use Illuminate\Support\Facades\Route;

// Store and update are authorized by their form requests.
Route::middleware('auth')->group(function (): void {
    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index')->can('viewAny', Payment::class);
    Route::get('invoices/{invoice}/payments/create', [PaymentController::class, 'create'])
        ->name('payments.create')->can('create', Payment::class)->can('view', 'invoice');
    Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show')->can('view', 'payment');
    Route::get('payments/{payment}/edit', [PaymentController::class, 'edit'])->name('payments.edit')->can('update', 'payment');
    Route::put('payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
    Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy')->can('delete', 'payment');
    Route::get('payments/{payment}/receipt', ReceiptPrintController::class)->name('payments.receipt')->can('print', 'payment');
    Route::post('payments/{payment}/verify', [PaymentController::class, 'verify'])->name('payments.verify')->can('approve', 'payment');
    Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject')->can('approve', 'payment');
    Route::post('payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void')->can('approve', 'payment');
});

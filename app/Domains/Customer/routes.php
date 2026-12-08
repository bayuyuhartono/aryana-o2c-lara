<?php

use App\Domains\Customer\Http\Controllers\CustomerActivationController;
use App\Domains\Customer\Http\Controllers\CustomerController;
use App\Domains\Customer\Models\Customer;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    // Store and update are authorized by their form requests.
    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index')->can('viewAny', Customer::class);
    Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create')->can('create', Customer::class);
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show')->can('view', 'customer');
    Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit')->can('update', 'customer');
    Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy')->can('delete', 'customer');

    Route::patch('customers/{customer}/activate', [CustomerActivationController::class, 'activate'])
        ->name('customers.activate')->can('update', 'customer');
    Route::patch('customers/{customer}/deactivate', [CustomerActivationController::class, 'deactivate'])
        ->name('customers.deactivate')->can('update', 'customer');
});

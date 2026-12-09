<?php

use App\Domains\Delivery\Http\Controllers\DeliveryNoteController;
use App\Domains\Delivery\Http\Controllers\DeliveryNotePrintController;
use App\Domains\Delivery\Models\DeliveryNote;
use Illuminate\Support\Facades\Route;

// Store and update are authorized by their form requests.
Route::middleware('auth')->group(function (): void {
    Route::get('delivery-notes', [DeliveryNoteController::class, 'index'])->name('delivery-notes.index')->can('viewAny', DeliveryNote::class);
    Route::get('purchase-orders/{purchaseOrder}/delivery-notes/create', [DeliveryNoteController::class, 'create'])
        ->name('delivery-notes.create')->can('create', DeliveryNote::class)->can('view', 'purchaseOrder');
    Route::post('purchase-orders/{purchaseOrder}/delivery-notes', [DeliveryNoteController::class, 'store'])->name('delivery-notes.store');
    Route::get('delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'show'])->name('delivery-notes.show')->can('view', 'deliveryNote');
    Route::get('delivery-notes/{deliveryNote}/edit', [DeliveryNoteController::class, 'edit'])->name('delivery-notes.edit')->can('update', 'deliveryNote');
    Route::put('delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'update'])->name('delivery-notes.update');
    Route::delete('delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'destroy'])->name('delivery-notes.destroy')->can('delete', 'deliveryNote');
    Route::post('delivery-notes/{deliveryNote}/issue', [DeliveryNoteController::class, 'issue'])->name('delivery-notes.issue')->can('update', 'deliveryNote');
    Route::get('delivery-notes/{deliveryNote}/print', DeliveryNotePrintController::class)->name('delivery-notes.print')->can('print', 'deliveryNote');
    Route::post('delivery-notes/{deliveryNote}/void', [DeliveryNoteController::class, 'void'])->name('delivery-notes.void')->can('void', 'deliveryNote');
});

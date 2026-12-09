<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class DeleteInvoiceDraft
{
    /**
     * @throws InvalidStatusTransition when the invoice is no longer a draft.
     */
    public function handle(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->getKey());

            if ($locked->status !== InvoiceDocumentStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $locked->delete();
        });
    }
}

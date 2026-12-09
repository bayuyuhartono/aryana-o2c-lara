<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class UpdateInvoiceDraft
{
    public function __construct(private SaveInvoiceDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidStatusTransition when the invoice is no longer a draft.
     */
    public function handle(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data): Invoice {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->getKey());

            if ($locked->status !== InvoiceDocumentStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            return $this->saveDraft->handle($locked, $locked->purchaseOrder, $data);
        });
    }
}

<?php

namespace App\Domains\Quotation\Listeners;

use App\Domains\PurchaseOrder\Events\PurchaseOrderLinkedToQuotation;
use App\Domains\Quotation\Actions\TransitionQuotation;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;

class MarkQuotationConverted
{
    public function __construct(private TransitionQuotation $transition) {}

    public function handle(PurchaseOrderLinkedToQuotation $event): void
    {
        $quotation = Quotation::query()->findOrFail($event->quotationId);

        if ($quotation->status === QuotationStatus::Approved) {
            $this->transition->handle($quotation, QuotationStatus::Converted, fn () => null, $event->actor);
        }
    }
}

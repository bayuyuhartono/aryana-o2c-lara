<?php

namespace App\Domains\Quotation\Listeners;

use App\Domains\PurchaseOrder\Events\PurchaseOrderUnlinkedFromQuotation;
use App\Domains\Quotation\Actions\TransitionQuotation;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;

class RestoreApprovedQuotation
{
    public function __construct(private TransitionQuotation $transition) {}

    public function handle(PurchaseOrderUnlinkedFromQuotation $event): void
    {
        $quotation = Quotation::query()->findOrFail($event->quotationId);

        if ($quotation->status === QuotationStatus::Converted) {
            $this->transition->handle($quotation, QuotationStatus::Approved, fn () => null, $event->actor);
        }
    }
}

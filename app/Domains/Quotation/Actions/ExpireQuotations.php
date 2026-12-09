<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;

/**
 * Mark every sent quotation past its validity date as expired. Safe to run repeatedly.
 */
class ExpireQuotations
{
    public function __construct(private TransitionQuotation $transition) {}

    /**
     * @return int number of quotations expired
     */
    public function handle(): int
    {
        $expired = 0;

        Quotation::query()
            ->where('status', QuotationStatus::Sent)
            ->whereDate('valid_until', '<', today())
            ->eachById(function (Quotation $quotation) use (&$expired): void {
                try {
                    $this->transition->handle($quotation, QuotationStatus::Expired, fn () => null);
                    $expired++;
                } catch (InvalidStatusTransition) {
                    // Approved, rejected or voided by a user since it was selected.
                }
            });

        return $expired;
    }
}

<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Events\QuotationApproved;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Record the customer's approval.
 */
class ApproveQuotation
{
    public function __construct(private TransitionQuotation $transition) {}

    /**
     * @throws InvalidStatusTransition
     * @throws ValidationException when the quotation is past its validity date.
     */
    public function handle(Quotation $quotation, User $actor): Quotation
    {
        return $this->transition->handle($quotation, QuotationStatus::Approved, function (Quotation $locked) use ($actor): void {
            // Converted may also move to Approved, but only through the purchase order listeners.
            if ($locked->status !== QuotationStatus::Sent) {
                throw InvalidStatusTransition::between($locked->status, QuotationStatus::Approved);
            }

            if ($locked->isPastValidity()) {
                throw ValidationException::withMessages(['valid_until' => __('The quotation has expired and cannot be approved.')]);
            }

            $locked->forceFill(['approved_at' => now(), 'approved_by' => $actor->id]);

            QuotationApproved::dispatch($locked);
        }, $actor);
    }
}

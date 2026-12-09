<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;

class RejectQuotation
{
    public function __construct(private TransitionQuotation $transition) {}

    /**
     * @throws InvalidStatusTransition
     */
    public function handle(Quotation $quotation, User $actor, ?string $reason = null): Quotation
    {
        return $this->transition->handle($quotation, QuotationStatus::Rejected, fn (Quotation $locked) => $locked->forceFill([
            'rejected_at' => now(),
            'rejected_by' => $actor->id,
            'rejection_reason' => filled($reason) ? trim($reason) : null,
        ]), $actor);
    }
}

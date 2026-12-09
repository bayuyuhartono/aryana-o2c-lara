<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Void a sent or approved quotation. The number is never reused.
 */
class VoidQuotation
{
    public function __construct(private TransitionQuotation $transition) {}

    /**
     * @throws InvalidStatusTransition
     * @throws ValidationException when no reason is given.
     */
    public function handle(Quotation $quotation, User $actor, string $reason): Quotation
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['void_reason' => __('A reason is required to void a document.')]);
        }

        return $this->transition->handle($quotation, QuotationStatus::Voided, fn (Quotation $locked) => $locked->forceFill([
            'voided_at' => now(),
            'voided_by' => $actor->id,
            'void_reason' => trim($reason),
        ]), $actor);
    }
}

<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

/**
 * The only hard delete among transaction documents: a draft has no number yet.
 */
class DeleteQuotationDraft
{
    /**
     * @throws InvalidStatusTransition when the quotation is no longer a draft.
     */
    public function handle(Quotation $quotation): void
    {
        DB::transaction(function () use ($quotation): void {
            $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if ($locked->status !== QuotationStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            $locked->delete();
        });
    }
}

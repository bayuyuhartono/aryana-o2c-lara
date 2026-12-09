<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;

class UpdateQuotationDraft
{
    public function __construct(private SaveQuotationDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data  See SaveQuotationDraft.
     *
     * @throws InvalidStatusTransition when the quotation is no longer a draft.
     */
    public function handle(Quotation $quotation, array $data): Quotation
    {
        return DB::transaction(function () use ($quotation, $data): Quotation {
            $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if ($locked->status !== QuotationStatus::Draft) {
                throw InvalidStatusTransition::notEditable($locked->status);
            }

            return $this->saveDraft->handle(
                $locked,
                $data,
                $locked->items()->pluck('product_id')->all(),
                $locked->customer_id,
            );
        });
    }
}

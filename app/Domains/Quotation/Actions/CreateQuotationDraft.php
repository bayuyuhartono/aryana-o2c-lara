<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateQuotationDraft
{
    public function __construct(private SaveQuotationDraft $saveDraft) {}

    /**
     * @param  array<string, mixed>  $data  See SaveQuotationDraft.
     */
    public function handle(array $data, User $actor): Quotation
    {
        return DB::transaction(function () use ($data, $actor): Quotation {
            $quotation = new Quotation;
            $quotation->forceFill(['status' => QuotationStatus::Draft, 'created_by' => $actor->id]);

            return $this->saveDraft->handle($quotation, $data);
        });
    }
}

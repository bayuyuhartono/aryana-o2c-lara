<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Models\QuotationItem;
use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Issue the quotation: snapshot customer, products and tax rates, final totals, then the number.
 */
class SendQuotation
{
    public function __construct(
        private TransitionQuotation $transition,
        private CalculateQuotationTotals $calculateTotals,
        private GenerateDocumentNumber $generateNumber,
    ) {}

    /**
     * @throws InvalidStatusTransition
     * @throws ValidationException when the customer or a product is inactive, or a tax rate is missing.
     */
    public function handle(Quotation $quotation, User $actor): Quotation
    {
        return $this->transition->handle($quotation, QuotationStatus::Sent, function (Quotation $locked) use ($actor): void {
            $customer = $locked->customer;
            $items = $locked->items()->with('product')->get();
            $errors = [];

            if ($locked->isPastValidity()) {
                $errors['valid_until'] = __('The validity date has passed; update it before sending.');
            }

            if (! $customer->is_active) {
                $errors['customer_id'] = __('The customer is inactive.');
            }

            $items->values()->each(function (QuotationItem $item, int $index) use (&$errors): void {
                if (! $item->product->is_active) {
                    $errors["items.{$index}.product_id"] = __('Product :code is inactive.', ['code' => $item->product->code]);
                }
            });

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $items->each(fn (QuotationItem $item) => $item->update([
                'product_code' => $item->product->code,
                'product_name' => $item->product->name,
            ]));

            $this->calculateTotals->handle($locked);

            $locked->forceFill([
                'customer_snapshot' => $customer->only([
                    'code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address',
                ]),
                'number' => $this->generateNumber->handle(DocumentType::Quotation, $locked->document_date),
                'issued_at' => now(),
                'issued_by' => $actor->id,
            ]);
        }, $actor);
    }
}

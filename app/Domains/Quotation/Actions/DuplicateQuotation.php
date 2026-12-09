<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Models\QuotationItem;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Support\DocumentCalculator;
use App\Domains\Shared\Support\Rupiah;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * New draft from any quotation: dated today, valid 30 days, product data and prices taken from the
 * master data. Inactive customers or products make it fail, like any new line.
 */
class DuplicateQuotation
{
    public const int DEFAULT_VALIDITY_DAYS = 30;

    public function __construct(
        private CreateQuotationDraft $createDraft,
        private DocumentCalculator $calculator,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Quotation $quotation, User $actor): Quotation
    {
        $items = $quotation->items()->with('product')->get();
        $subtotal = $items->sum(fn (QuotationItem $item): int => $this->calculator
            ->lineSubtotal($item->quantity, $item->product->standard_price)->toInt());
        $discountValue = $quotation->discount_value;

        // Master prices may have dropped below a fixed discount.
        if ($quotation->discount_type === DiscountType::Nominal) {
            $discountValue = (string) BigDecimal::min(Rupiah::of($discountValue), $subtotal);
        }

        return $this->createDraft->handle([
            ...$quotation->only(['customer_id', 'payment_term_days', 'payment_terms_note', 'apply_vat', 'apply_income_tax23', 'notes']),
            'discount_type' => $quotation->discount_type,
            'discount_value' => $discountValue,
            'document_date' => today()->toDateString(),
            'valid_until' => today()->addDays(self::DEFAULT_VALIDITY_DAYS)->toDateString(),
            'items' => $items->map(fn (QuotationItem $item): array => [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->product->standard_price,
                'notes' => $item->notes,
            ])->all(),
        ], $actor);
    }
}

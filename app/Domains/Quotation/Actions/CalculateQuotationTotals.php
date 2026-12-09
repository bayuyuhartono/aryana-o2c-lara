<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Models\QuotationItem;
use App\Domains\Shared\Actions\FindEffectiveTaxRate;
use App\Domains\Shared\Data\Discount;
use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Exceptions\TaxRateNotFound;
use App\Domains\Shared\Support\DocumentCalculator;
use App\Domains\Shared\Support\Percentage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Recalculate tax rates (effective on the document date) and totals from the quotation's lines.
 * The result is force filled on the model; the caller saves it.
 */
class CalculateQuotationTotals
{
    public const int MAX_SUBTOTAL = 999_999_999_999_999;

    public function __construct(
        private DocumentCalculator $calculator,
        private FindEffectiveTaxRate $findEffectiveTaxRate,
    ) {}

    /**
     * @throws ValidationException when a tax rate is missing or the discount or subtotal is invalid.
     */
    public function handle(Quotation $quotation): Quotation
    {
        $vatRate = $this->rate($quotation, 'apply_vat', TaxType::Vat);
        $incomeTax23Rate = $this->rate($quotation, 'apply_income_tax23', TaxType::IncomeTax23);
        $lineSubtotals = $quotation->items()->get()->map(fn (QuotationItem $item): int => $item->line_subtotal)->all();

        if (array_sum($lineSubtotals) > self::MAX_SUBTOTAL) {
            throw ValidationException::withMessages(['items' => __('The quotation total is too large.')]);
        }

        try {
            $discount = $quotation->discount_type === null
                ? null
                : Discount::from($quotation->discount_type, (string) $quotation->discount_value);
            $totals = $this->calculator->calculate($lineSubtotals, $discount, $vatRate, $incomeTax23Rate);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'discount_value' => __('The discount may not exceed the subtotal or 100 percent.'),
            ]);
        }

        return $quotation->forceFill([
            'vat_rate' => $vatRate?->value,
            'income_tax23_rate' => $incomeTax23Rate?->value,
            'subtotal' => $totals->subtotal->toInt(),
            'discount_amount' => $totals->discountAmount->toInt(),
            'tax_base' => $totals->taxBase->toInt(),
            'vat_amount' => $totals->vatAmount->toInt(),
            'income_tax23_amount' => $totals->incomeTax23Amount->toInt(),
            'grand_total' => $totals->grandTotal->toInt(),
            'amount_due' => $totals->amountDue->toInt(),
        ]);
    }

    private function rate(Quotation $quotation, string $flag, TaxType $taxType): ?Percentage
    {
        if (! $quotation->{$flag}) {
            return null;
        }

        try {
            return $this->findEffectiveTaxRate->handle($taxType, $quotation->document_date)->percentage();
        } catch (TaxRateNotFound $exception) {
            throw ValidationException::withMessages([$flag => $exception->getMessage()]);
        }
    }
}

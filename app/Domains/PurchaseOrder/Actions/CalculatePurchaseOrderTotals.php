<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\Shared\Actions\FindEffectiveTaxRate;
use App\Domains\Shared\Data\Discount;
use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Exceptions\TaxRateNotFound;
use App\Domains\Shared\Support\DocumentCalculator;
use App\Domains\Shared\Support\Percentage;
use App\Domains\Shared\Support\Rupiah;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Recalculate tax rates, totals and material cost. The result is force filled; the caller saves.
 */
class CalculatePurchaseOrderTotals
{
    public const int MAX_TOTAL = 999_999_999_999_999;

    public function __construct(
        private DocumentCalculator $calculator,
        private FindEffectiveTaxRate $findEffectiveTaxRate,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        $items = $purchaseOrder->items()->with('materials')->get();
        $vatRate = $this->rate($purchaseOrder, 'apply_vat', 'vat_rate', TaxType::Vat);
        $incomeTax23Rate = $this->rate($purchaseOrder, 'apply_income_tax23', 'income_tax23_rate', TaxType::IncomeTax23);
        $subtotals = $items->map(fn (PurchaseOrderItem $item): int => $item->line_subtotal)->all();
        $materialCost = $items->reduce(fn ($total, PurchaseOrderItem $item) => $total->plus($item->materialCost()), Rupiah::zero());

        if (array_sum($subtotals) > self::MAX_TOTAL || $materialCost->isGreaterThan(self::MAX_TOTAL)) {
            throw ValidationException::withMessages(['items' => __('The order total is too large.')]);
        }

        try {
            $discount = $purchaseOrder->discount_type === null
                ? null
                : Discount::from($purchaseOrder->discount_type, (string) $purchaseOrder->discount_value);
            $totals = $this->calculator->calculate($subtotals, $discount, $vatRate, $incomeTax23Rate);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'discount_value' => __('The discount may not exceed the subtotal or 100 percent.'),
            ]);
        }

        return $purchaseOrder->forceFill([
            'vat_rate' => $vatRate?->value,
            'income_tax23_rate' => $incomeTax23Rate?->value,
            'subtotal' => $totals->subtotal->toInt(),
            'discount_amount' => $totals->discountAmount->toInt(),
            'tax_base' => $totals->taxBase->toInt(),
            'vat_amount' => $totals->vatAmount->toInt(),
            'income_tax23_amount' => $totals->incomeTax23Amount->toInt(),
            'grand_total' => $totals->grandTotal->toInt(),
            'amount_due' => $totals->amountDue->toInt(),
            'material_cost_total' => $materialCost->toInt(),
        ]);
    }

    /**
     * An issued order keeps the rate it was issued with.
     */
    private function rate(PurchaseOrder $purchaseOrder, string $flag, string $column, TaxType $taxType): ?Percentage
    {
        if (! $purchaseOrder->{$flag}) {
            return null;
        }

        if ($purchaseOrder->issued_at !== null && $purchaseOrder->{$column} !== null) {
            return Percentage::of($purchaseOrder->{$column});
        }

        try {
            return $this->findEffectiveTaxRate->handle($taxType, $purchaseOrder->document_date)->percentage();
        } catch (TaxRateNotFound $exception) {
            throw ValidationException::withMessages([$flag => $exception->getMessage()]);
        }
    }
}

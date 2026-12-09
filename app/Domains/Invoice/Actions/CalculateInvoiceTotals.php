<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Data\Discount;
use App\Domains\Shared\Support\DocumentCalculator;
use App\Domains\Shared\Support\Percentage;
use Illuminate\Validation\ValidationException;

/**
 * Totals of an invoice: the discount "closes the gap" against the order's other active invoices
 * (see DocumentCalculator::discountShareClosingGap), and VAT / income tax art. 23 inherit the order's
 * snapshot rates and are calculated on this invoice's tax base. The result is force filled.
 *
 * For a final result call it inside the purchase order lock; on a draft it is only an estimate.
 */
class CalculateInvoiceTotals
{
    public function __construct(private DocumentCalculator $calculator) {}

    /**
     * @throws ValidationException when the totals cannot be calculated.
     */
    public function handle(Invoice $invoice, PurchaseOrder $purchaseOrder): Invoice
    {
        $subtotal = (int) $invoice->items()->sum('line_total');
        $others = Invoice::query()
            ->where('purchase_order_id', $purchaseOrder->id)
            ->whereIn('status', InvoiceDocumentStatus::active())
            ->when($invoice->exists, fn ($query) => $query->whereKeyNot($invoice->getKey()));

        $share = $this->calculator->discountShareClosingGap(
            $purchaseOrder->discount_amount,
            $purchaseOrder->subtotal,
            $subtotal,
            (clone $others)->sum('subtotal'),
            (clone $others)->sum('discount_amount'),
        );

        $vatRate = $purchaseOrder->apply_vat && $purchaseOrder->vat_rate !== null ? Percentage::of($purchaseOrder->vat_rate) : null;
        $incomeTax23Rate = $purchaseOrder->apply_income_tax23 && $purchaseOrder->income_tax23_rate !== null ? Percentage::of($purchaseOrder->income_tax23_rate) : null;
        $totals = $this->calculator->calculate([$subtotal], Discount::nominal($share), $vatRate, $incomeTax23Rate);

        return $invoice->forceFill([
            'subtotal' => $totals->subtotal->toInt(),
            'discount_amount' => $totals->discountAmount->toInt(),
            'dpp' => $totals->taxBase->toInt(),
            'vat_rate' => $vatRate?->value,
            'vat_amount' => $totals->vatAmount->toInt(),
            'income_tax23_rate' => $incomeTax23Rate?->value,
            'income_tax23_amount' => $totals->incomeTax23Amount->toInt(),
            'grand_total' => $totals->grandTotal->toInt(),
            'amount_due' => $totals->amountDue->toInt(),
        ]);
    }
}

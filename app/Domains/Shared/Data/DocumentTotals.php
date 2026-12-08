<?php

namespace App\Domains\Shared\Data;

use Brick\Math\BigDecimal;

/**
 * Calculated document totals (Quotation, PO, Invoice). All amounts are whole rupiah.
 *
 * - taxBase (DPP) = subtotal - discountAmount
 * - grandTotal = taxBase + vatAmount (the total printed on the document)
 * - amountDue = grandTotal - incomeTax23Amount (paid by the customer, who withholds income tax art. 23)
 */
final readonly class DocumentTotals
{
    public function __construct(
        public BigDecimal $subtotal,
        public BigDecimal $discountAmount,
        public BigDecimal $taxBase,
        public BigDecimal $vatAmount,
        public BigDecimal $grandTotal,
        public BigDecimal $incomeTax23Amount,
        public BigDecimal $amountDue,
    ) {}

    /**
     * Values ready to store in decimal columns.
     *
     * @return array{subtotal: string, discount_amount: string, tax_base: string, vat_amount: string, grand_total: string, income_tax_23_amount: string, amount_due: string}
     */
    public function toArray(): array
    {
        return [
            'subtotal' => (string) $this->subtotal,
            'discount_amount' => (string) $this->discountAmount,
            'tax_base' => (string) $this->taxBase,
            'vat_amount' => (string) $this->vatAmount,
            'grand_total' => (string) $this->grandTotal,
            'income_tax_23_amount' => (string) $this->incomeTax23Amount,
            'amount_due' => (string) $this->amountDue,
        ];
    }
}

<?php

namespace App\Domains\Shared\Support;

use App\Domains\Shared\Data\Discount;
use App\Domains\Shared\Data\DocumentTotals;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use InvalidArgumentException;

/**
 * Calculates subtotal, discount, VAT, income tax art. 23, and discount proration across invoices without floats.
 */
class DocumentCalculator
{
    /**
     * Line subtotal: quantity × unit price, rounded to whole rupiah.
     */
    public function lineSubtotal(BigNumber|int|string $quantity, BigNumber|int|string $unitPrice): BigDecimal
    {
        return Rupiah::of(BigDecimal::of($quantity)->multipliedBy($unitPrice));
    }

    /**
     * Calculate document totals. A null rate means that tax checkbox is unchecked.
     *
     * @param  iterable<BigNumber|int|string>  $lineSubtotals
     */
    public function calculate(
        iterable $lineSubtotals,
        ?Discount $discount = null,
        ?Percentage $vatRate = null,
        ?Percentage $incomeTax23Rate = null,
    ): DocumentTotals {
        $subtotal = Rupiah::zero();

        foreach ($lineSubtotals as $lineSubtotal) {
            $subtotal = $subtotal->plus(Rupiah::of($lineSubtotal));
        }

        $discountAmount = $discount?->amountFor($subtotal) ?? Rupiah::zero();
        $taxBase = $subtotal->minus($discountAmount);
        $vatAmount = $vatRate?->applyTo($taxBase) ?? Rupiah::zero();
        $grandTotal = $taxBase->plus($vatAmount);
        $incomeTax23Amount = $incomeTax23Rate?->applyTo($taxBase) ?? Rupiah::zero();

        return new DocumentTotals(
            subtotal: $subtotal,
            discountAmount: $discountAmount,
            taxBase: $taxBase,
            vatAmount: $vatAmount,
            grandTotal: $grandTotal,
            incomeTax23Amount: $incomeTax23Amount,
            amountDue: $grandTotal->minus($incomeTax23Amount),
        );
    }

    /**
     * The PO discount share for one invoice, prorated by value with cumulative rounding:
     *
     *     share = round(D × (previous + invoice) / S) − round(D × previous / S)
     *
     * D = PO discount, S = PO subtotal, "previous" = total subtotal of invoices billed before this one.
     * Because D ≤ S, a share never exceeds its invoice subtotal, and once the cumulative subtotal = S
     * the shares add up to exactly D (the closing invoice automatically absorbs the rounding remainder).
     *
     * @param  BigNumber|int|string  $orderDiscount  PO discount amount in rupiah, including the result of percentage discounts.
     * @param  BigNumber|int|string  $previouslyInvoicedSubtotal  Total subtotal of invoices for this PO before the current invoice.
     *
     * @throws InvalidArgumentException when the discount or the cumulative subtotal exceeds the PO subtotal.
     */
    public function discountShareForInvoice(
        BigNumber|int|string $orderDiscount,
        BigNumber|int|string $orderSubtotal,
        BigNumber|int|string $invoiceSubtotal,
        BigNumber|int|string $previouslyInvoicedSubtotal,
    ): BigDecimal {
        $orderDiscount = Rupiah::of($orderDiscount);
        $orderSubtotal = Rupiah::of($orderSubtotal);
        $previouslyInvoicedSubtotal = Rupiah::of($previouslyInvoicedSubtotal);
        $cumulativeSubtotal = $previouslyInvoicedSubtotal->plus(Rupiah::of($invoiceSubtotal));

        if ($orderDiscount->isGreaterThan($orderSubtotal)) {
            throw new InvalidArgumentException('The PO discount exceeds the PO subtotal.');
        }

        if ($cumulativeSubtotal->isGreaterThan($orderSubtotal)) {
            throw new InvalidArgumentException('The cumulative invoice subtotal exceeds the PO subtotal.');
        }

        return $this->cumulativeDiscount($orderDiscount, $orderSubtotal, $cumulativeSubtotal)
            ->minus($this->cumulativeDiscount($orderDiscount, $orderSubtotal, $previouslyInvoicedSubtotal));
    }

    /**
     * Prorate the discount across several invoices at once; the array order is the billing order.
     * The result equals calling discountShareForInvoice() one invoice at a time.
     *
     * @param  list<BigNumber|int|string>  $invoiceSubtotals
     * @return list<BigDecimal>
     */
    public function prorateDiscount(BigNumber|int|string $orderDiscount, array $invoiceSubtotals): array
    {
        $orderSubtotal = Rupiah::zero();

        foreach ($invoiceSubtotals as $invoiceSubtotal) {
            $orderSubtotal = $orderSubtotal->plus(Rupiah::of($invoiceSubtotal));
        }

        $shares = [];
        $previouslyInvoicedSubtotal = Rupiah::zero();

        foreach ($invoiceSubtotals as $invoiceSubtotal) {
            $shares[] = $this->discountShareForInvoice($orderDiscount, $orderSubtotal, $invoiceSubtotal, $previouslyInvoicedSubtotal);
            $previouslyInvoicedSubtotal = $previouslyInvoicedSubtotal->plus(Rupiah::of($invoiceSubtotal));
        }

        return $shares;
    }

    /**
     * The discount share of an invoice that "closes the gap", for a discount prorated over invoices
     * that may be voided and reissued in any order:
     *
     *     share = round(D × (A + c) / S) − Σ active shares, kept within [0, c]
     *
     * D = the order's current discount, S = the order's current subtotal, A = total subtotal of the
     * order's other ACTIVE invoices, c = this invoice's subtotal, "Σ active shares" = discount already
     * given on those other invoices. Without any void this equals discountShareForInvoice (A is the
     * previously invoiced subtotal and the shares sum to round(D × A / S)); when an invoice in the
     * middle was voided, the next one picks up the difference, so once everything is invoiced the
     * active discounts add up to D exactly. The clamp only bites in extreme rupiah-level cases.
     *
     * @param  BigNumber|int|string  $orderDiscount  D
     * @param  BigNumber|int|string  $orderSubtotal  S
     * @param  BigNumber|int|string  $invoiceSubtotal  c
     * @param  BigNumber|int|string  $activeSubtotals  A
     * @param  BigNumber|int|string  $activeShares  Σ active shares
     */
    public function discountShareClosingGap(
        BigNumber|int|string $orderDiscount,
        BigNumber|int|string $orderSubtotal,
        BigNumber|int|string $invoiceSubtotal,
        BigNumber|int|string $activeSubtotals,
        BigNumber|int|string $activeShares,
    ): BigDecimal {
        $invoiceSubtotal = Rupiah::of($invoiceSubtotal);
        $cumulative = Rupiah::of($activeSubtotals)->plus($invoiceSubtotal);
        $share = $this->cumulativeDiscount(Rupiah::of($orderDiscount), Rupiah::of($orderSubtotal), $cumulative)
            ->minus(Rupiah::of($activeShares));

        return BigDecimal::max(Rupiah::zero(), BigDecimal::min($share, $invoiceSubtotal));
    }

    /**
     * round(D × cumulative subtotal / S): the discount that should be allocated up to that point.
     */
    private function cumulativeDiscount(BigDecimal $orderDiscount, BigDecimal $orderSubtotal, BigDecimal $cumulativeSubtotal): BigDecimal
    {
        if ($orderSubtotal->isZero()) {
            return Rupiah::zero();
        }

        return $orderDiscount
            ->multipliedBy($cumulativeSubtotal)
            ->dividedBy($orderSubtotal, Rupiah::SCALE, Rupiah::ROUNDING);
    }
}

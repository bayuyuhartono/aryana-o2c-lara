<?php

namespace App\Domains\Shared\Support;

use App\Domains\Shared\Data\Discount;
use App\Domains\Shared\Data\DocumentTotals;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use InvalidArgumentException;

/**
 * Hitung subtotal, diskon, PPN, PPh 23, dan prorata diskon antar invoice tanpa float.
 */
class DocumentCalculator
{
    /**
     * Subtotal satu baris item: qty × harga satuan, dibulatkan ke rupiah utuh.
     */
    public function lineSubtotal(BigNumber|int|string $quantity, BigNumber|int|string $unitPrice): BigDecimal
    {
        return Rupiah::of(BigDecimal::of($quantity)->multipliedBy($unitPrice));
    }

    /**
     * Hitung total dokumen. Tarif null berarti checkbox pajak itu tidak dicentang.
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
     * Bagian diskon PO untuk satu invoice, prorata berdasarkan nilai dengan pembulatan kumulatif:
     *
     *     share = round(D × (sebelumnya + invoice) / S) − round(D × sebelumnya / S)
     *
     * D = diskon PO, S = subtotal PO, "sebelumnya" = total subtotal invoice yang sudah ditagih sebelum invoice ini.
     * Karena D ≤ S, share tidak pernah melebihi subtotal invoice, dan begitu subtotal kumulatif = S
     * jumlah semua share = D persis (invoice penutup otomatis menerima sisa pembulatan).
     *
     * @param  BigNumber|int|string  $orderDiscount  Nominal diskon PO (sudah dalam rupiah, termasuk hasil diskon persen).
     * @param  BigNumber|int|string  $previouslyInvoicedSubtotal  Total subtotal invoice PO ini sebelum invoice ini.
     *
     * @throws InvalidArgumentException kalau diskon melebihi subtotal PO atau subtotal kumulatif melebihi subtotal PO.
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
            throw new InvalidArgumentException('Diskon PO melebihi subtotal PO.');
        }

        if ($cumulativeSubtotal->isGreaterThan($orderSubtotal)) {
            throw new InvalidArgumentException('Subtotal invoice kumulatif melebihi subtotal PO.');
        }

        return $this->cumulativeDiscount($orderDiscount, $orderSubtotal, $cumulativeSubtotal)
            ->minus($this->cumulativeDiscount($orderDiscount, $orderSubtotal, $previouslyInvoicedSubtotal));
    }

    /**
     * Prorata diskon ke beberapa invoice sekaligus, dengan urutan array sebagai urutan penagihan.
     * Hasilnya sama dengan memanggil discountShareForInvoice() satu per satu.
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
     * round(D × subtotal kumulatif / S): total diskon yang semestinya sudah teralokasi sampai titik itu.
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

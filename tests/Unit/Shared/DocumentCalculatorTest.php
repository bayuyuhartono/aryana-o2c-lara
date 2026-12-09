<?php

use App\Domains\Shared\Data\Discount;
use App\Domains\Shared\Support\DocumentCalculator;
use App\Domains\Shared\Support\Percentage;
use Brick\Math\BigDecimal;

/**
 * @param  list<BigDecimal>  $amounts
 * @return list<string>
 */
function rupiahStrings(array $amounts): array
{
    return array_map(fn (BigDecimal $amount): string => (string) $amount, $amounts);
}

test('a line subtotal is quantity times price, rounded to whole rupiah', function (string $quantity, string $unitPrice, string $expectedSubtotal) {
    $lineSubtotal = (new DocumentCalculator)->lineSubtotal($quantity, $unitPrice);

    expect((string) $lineSubtotal)->toBe($expectedSubtotal);
})->with([
    'whole quantity' => ['3', '1250000', '3750000'],
    'half is rounded up' => ['2.5', '999', '2498'],
    'below half is rounded down' => ['1.5', '333', '500'],
]);

test('VAT and income tax art. 23 are calculated on the tax base after a fixed discount', function () {
    $totals = (new DocumentCalculator)->calculate(
        ['10000000', '5000000'],
        Discount::nominal('1500000'),
        Percentage::of('11'),
        Percentage::of('2'),
    );

    expect($totals->toArray())->toBe([
        'subtotal' => '15000000',
        'discount_amount' => '1500000',
        'tax_base' => '13500000',
        'vat_amount' => '1485000',
        'grand_total' => '14985000',
        'income_tax_23_amount' => '270000',
        'amount_due' => '14715000',
    ]);
});

test('a percentage discount is calculated on the subtotal', function () {
    $totals = (new DocumentCalculator)->calculate(['15000000'], Discount::percentage('12.5'), Percentage::of('11'));

    expect((string) $totals->discountAmount)->toBe('1875000')
        ->and((string) $totals->taxBase)->toBe('13125000')
        ->and((string) $totals->vatAmount)->toBe('1443750')
        ->and((string) $totals->grandTotal)->toBe('14568750');
});

test('total equals subtotal without discounts or taxes', function () {
    $totals = (new DocumentCalculator)->calculate(['2500000', '1250000']);

    expect((string) $totals->discountAmount)->toBe('0')
        ->and((string) $totals->vatAmount)->toBe('0')
        ->and((string) $totals->incomeTax23Amount)->toBe('0')
        ->and((string) $totals->amountDue)->toBe('3750000');
});

test('tax is rounded half up to whole rupiah', function (string $taxBase, string $expectedVat) {
    $totals = (new DocumentCalculator)->calculate([$taxBase], vatRate: Percentage::of('11'));

    expect((string) $totals->vatAmount)->toBe($expectedVat);
})->with([
    'exactly half' => ['50', '6'],
    'below half' => ['1234567', '135802'],
]);

test('income tax art. 23 reduces the amount due without changing the document total', function () {
    $totals = (new DocumentCalculator)->calculate(['1000000'], vatRate: Percentage::of('11'), incomeTax23Rate: Percentage::of('2'));

    expect((string) $totals->grandTotal)->toBe('1110000')
        ->and((string) $totals->incomeTax23Amount)->toBe('20000')
        ->and((string) $totals->amountDue)->toBe('1090000');
});

test('fixed discounts exceeding the subtotal are rejected', function () {
    (new DocumentCalculator)->calculate(['1000000'], Discount::nominal('1000001'));
})->throws(InvalidArgumentException::class);

test('percentages outside 0 to 100 are rejected', function (string $percent) {
    Discount::percentage($percent);
})->with(['negative' => '-1', 'over one hundred' => '100.01'])->throws(InvalidArgumentException::class);

test('discount is prorated by value, not quantity', function () {
    $shares = (new DocumentCalculator)->prorateDiscount('500000', ['2000000', '8000000']);

    expect(rupiahStrings($shares))->toBe(['100000', '400000']);
});

test('cumulative rounding allocates the remainder and discount shares equal the PO discount exactly', function () {
    $shares = (new DocumentCalculator)->prorateDiscount('1000000', ['3333333', '3333333', '3333334']);

    expect(rupiahStrings($shares))->toBe(['333333', '333334', '333333'])
        ->and((string) BigDecimal::sum(...$shares))->toBe('1000000');
});

test('QA regression: discount does not exceed the small closing invoice subtotal', function () {
    $calculator = new DocumentCalculator;
    $invoiceSubtotals = ['1', '1', '1', '1', '1', '1', '1', '1', '2'];

    $shares = $calculator->prorateDiscount('4', $invoiceSubtotals);

    expect(rupiahStrings($shares))->toBe(['0', '1', '0', '1', '0', '0', '1', '0', '1']);

    foreach ($invoiceSubtotals as $index => $invoiceSubtotal) {
        $invoiceTotals = $calculator->calculate([$invoiceSubtotal], Discount::nominal($shares[$index]));

        expect((string) $invoiceTotals->discountAmount)->toBe((string) $shares[$index]);
    }
});

test('each discount share stays within the invoice subtotal and shares sum to the PO discount', function (string $orderDiscount, array $invoiceSubtotals) {
    $shares = (new DocumentCalculator)->prorateDiscount($orderDiscount, $invoiceSubtotals);

    foreach ($invoiceSubtotals as $index => $invoiceSubtotal) {
        expect($shares[$index]->isNegative())->toBeFalse()
            ->and($shares[$index]->isLessThanOrEqualTo($invoiceSubtotal))->toBeTrue();
    }

    expect((string) BigDecimal::sum(...$shares))->toBe($orderDiscount);
})->with([
    'QA case' => ['4', ['1', '1', '1', '1', '1', '1', '1', '1', '2']],
    'small subtotals' => ['2', ['1', '1', '1']],
    'small increasing subtotals' => ['5', ['1', '2', '3', '1']],
    'discount equal to the full subtotal' => ['10', ['3', '3', '4']],
    'zero discount' => ['0', ['1000', '2000']],
    'single invoice' => ['777777', ['5000000']],
    'large indivisible values' => ['1000001', ['3333333', '1', '6666667', '7']],
]);

test('sequential invoicing produces the same discount shares as one-time proration', function () {
    $calculator = new DocumentCalculator;
    $invoiceSubtotals = ['2500000', '1', '4999999', '2500000'];
    $orderSubtotal = '10000000';
    $orderDiscount = '1234567';

    $incrementalShares = [];
    $previouslyInvoicedSubtotal = BigDecimal::zero();

    foreach ($invoiceSubtotals as $invoiceSubtotal) {
        $incrementalShares[] = $calculator->discountShareForInvoice($orderDiscount, $orderSubtotal, $invoiceSubtotal, $previouslyInvoicedSubtotal);
        $previouslyInvoicedSubtotal = $previouslyInvoicedSubtotal->plus($invoiceSubtotal);
    }

    expect(rupiahStrings($incrementalShares))->toBe(rupiahStrings($calculator->prorateDiscount($orderDiscount, $invoiceSubtotals)));
});

test('proration rejects discounts or cumulative invoices exceeding the PO subtotal', function (string $orderDiscount, string $invoiceSubtotal, string $previouslyInvoicedSubtotal) {
    (new DocumentCalculator)->discountShareForInvoice($orderDiscount, '300', $invoiceSubtotal, $previouslyInvoicedSubtotal);
})->with([
    'discount exceeds the PO subtotal' => ['301', '100', '0'],
    'cumulative billing exceeds the PO subtotal' => ['100', '101', '200'],
])->throws(InvalidArgumentException::class);

test('the gap-closing share equals the cumulative share when nothing was voided', function (string $discount, array $invoiceSubtotals) {
    $calculator = new DocumentCalculator;
    $orderSubtotal = (string) BigDecimal::sum(...$invoiceSubtotals);
    $expected = $calculator->prorateDiscount($discount, $invoiceSubtotals);
    $activeSubtotals = BigDecimal::zero();
    $activeShares = BigDecimal::zero();

    foreach ($invoiceSubtotals as $index => $invoiceSubtotal) {
        $share = $calculator->discountShareClosingGap($discount, $orderSubtotal, $invoiceSubtotal, $activeSubtotals, $activeShares);

        expect((string) $share)->toBe((string) $expected[$index]);
        $activeSubtotals = $activeSubtotals->plus($invoiceSubtotal);
        $activeShares = $activeShares->plus($share);
    }
})->with([
    'QA data' => ['100001', ['4000000', '6333333', '666666']],
    'tiny subtotals' => ['4', ['1', '1', '1', '1', '1', '1', '1', '1', '2']],
    'full discount' => ['10', ['3', '3', '4']],
    'no discount' => ['0', ['1000', '2000']],
    'one invoice' => ['777777', ['5000000']],
]);

test('after a void in the middle the next invoice closes the gap and the active discounts add up to the order discount', function (string $discount, array $subtotals, int $voided) {
    $calculator = new DocumentCalculator;
    $orderSubtotal = (string) array_sum(array_map('intval', $subtotals));
    $shares = [];
    $invoiced = 0;

    foreach ($subtotals as $index => $subtotal) {
        $shares[$index] = (int) (string) $calculator->discountShareClosingGap($discount, $orderSubtotal, $subtotal, $invoiced, array_sum($shares));
        $invoiced += (int) $subtotal;
    }

    // Void one invoice and reissue it: the others are the "active" ones.
    $others = array_diff_key($subtotals, [$voided => true]);
    $activeShares = array_sum(array_intersect_key($shares, $others));
    $reissued = $calculator->discountShareClosingGap($discount, $orderSubtotal, $subtotals[$voided], array_sum(array_map('intval', $others)), $activeShares);

    expect($activeShares + (int) (string) $reissued)->toBe((int) $discount)
        ->and($reissued->isNegative())->toBeFalse()
        ->and($reissued->isLessThanOrEqualTo($subtotals[$voided]))->toBeTrue();
})->with([
    'middle voided' => ['100001', ['4000000', '6333333', '666666'], 1],
    'first voided' => ['100001', ['4000000', '6333333', '666666'], 0],
    'last voided' => ['100001', ['4000000', '6333333', '666666'], 2],
    'small values' => ['4', ['1', '1', '1', '1', '1', '1', '1', '1', '2'], 4],
    'no discount' => ['0', ['1000', '2000', '3000'], 1],
]);

test('the gap-closing share is clamped to the invoice subtotal and never negative', function () {
    $calculator = new DocumentCalculator;

    expect((string) $calculator->discountShareClosingGap('1000', '1000', '10', '0', '0'))->toBe('10')
        ->and((string) $calculator->discountShareClosingGap('10', '1000', '100', '0', '50'))->toBe('0')
        ->and((string) $calculator->discountShareClosingGap('0', '0', '0', '0', '0'))->toBe('0');
});

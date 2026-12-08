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

test('subtotal baris adalah qty dikali harga, dibulatkan ke rupiah utuh', function (string $quantity, string $unitPrice, string $expectedSubtotal) {
    $lineSubtotal = (new DocumentCalculator)->lineSubtotal($quantity, $unitPrice);

    expect((string) $lineSubtotal)->toBe($expectedSubtotal);
})->with([
    'qty bulat' => ['3', '1250000', '3750000'],
    'pecahan setengah dibulatkan ke atas' => ['2.5', '999', '2498'],
    'pecahan di bawah setengah dibulatkan ke bawah' => ['1.5', '333', '500'],
]);

test('diskon nominal, PPN, dan PPh 23 dihitung dari DPP', function () {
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

test('diskon persen dihitung dari subtotal', function () {
    $totals = (new DocumentCalculator)->calculate(['15000000'], Discount::percentage('12.5'), Percentage::of('11'));

    expect((string) $totals->discountAmount)->toBe('1875000')
        ->and((string) $totals->taxBase)->toBe('13125000')
        ->and((string) $totals->vatAmount)->toBe('1443750')
        ->and((string) $totals->grandTotal)->toBe('14568750');
});

test('tanpa diskon dan pajak, total sama dengan subtotal', function () {
    $totals = (new DocumentCalculator)->calculate(['2500000', '1250000']);

    expect((string) $totals->discountAmount)->toBe('0')
        ->and((string) $totals->vatAmount)->toBe('0')
        ->and((string) $totals->incomeTax23Amount)->toBe('0')
        ->and((string) $totals->amountDue)->toBe('3750000');
});

test('pajak dibulatkan setengah ke atas ke rupiah utuh', function (string $taxBase, string $expectedVat) {
    $totals = (new DocumentCalculator)->calculate([$taxBase], vatRate: Percentage::of('11'));

    expect((string) $totals->vatAmount)->toBe($expectedVat);
})->with([
    'tepat setengah' => ['50', '6'],
    'di bawah setengah' => ['1234567', '135802'],
]);

test('PPh 23 memotong nilai yang dibayar tanpa mengubah total dokumen', function () {
    $totals = (new DocumentCalculator)->calculate(['1000000'], vatRate: Percentage::of('11'), incomeTax23Rate: Percentage::of('2'));

    expect((string) $totals->grandTotal)->toBe('1110000')
        ->and((string) $totals->incomeTax23Amount)->toBe('20000')
        ->and((string) $totals->amountDue)->toBe('1090000');
});

test('diskon nominal melebihi subtotal ditolak', function () {
    (new DocumentCalculator)->calculate(['1000000'], Discount::nominal('1000001'));
})->throws(InvalidArgumentException::class);

test('persentase di luar 0 sampai 100 ditolak', function (string $percent) {
    Discount::percentage($percent);
})->with(['negatif' => '-1', 'lebih dari seratus' => '100.01'])->throws(InvalidArgumentException::class);

test('prorata diskon berdasarkan nilai, bukan qty', function () {
    $shares = (new DocumentCalculator)->prorateDiscount('500000', ['2000000', '8000000']);

    expect(rupiahStrings($shares))->toBe(['100000', '400000']);
});

test('pembulatan kumulatif membagi sisa pembulatan dan total diskon sama persis dengan PO', function () {
    $shares = (new DocumentCalculator)->prorateDiscount('1000000', ['3333333', '3333333', '3333334']);

    expect(rupiahStrings($shares))->toBe(['333333', '333334', '333333'])
        ->and((string) BigDecimal::sum(...$shares))->toBe('1000000');
});

test('regresi QA: diskon tidak melebihi subtotal invoice penutup yang kecil', function () {
    $calculator = new DocumentCalculator;
    $invoiceSubtotals = ['1', '1', '1', '1', '1', '1', '1', '1', '2'];

    $shares = $calculator->prorateDiscount('4', $invoiceSubtotals);

    expect(rupiahStrings($shares))->toBe(['0', '1', '0', '1', '0', '0', '1', '0', '1']);

    foreach ($invoiceSubtotals as $index => $invoiceSubtotal) {
        $invoiceTotals = $calculator->calculate([$invoiceSubtotal], Discount::nominal($shares[$index]));

        expect((string) $invoiceTotals->discountAmount)->toBe((string) $shares[$index]);
    }
});

test('setiap bagian diskon tidak melebihi subtotal invoice dan jumlahnya sama dengan diskon PO', function (string $orderDiscount, array $invoiceSubtotals) {
    $shares = (new DocumentCalculator)->prorateDiscount($orderDiscount, $invoiceSubtotals);

    foreach ($invoiceSubtotals as $index => $invoiceSubtotal) {
        expect($shares[$index]->isNegative())->toBeFalse()
            ->and($shares[$index]->isLessThanOrEqualTo($invoiceSubtotal))->toBeTrue();
    }

    expect((string) BigDecimal::sum(...$shares))->toBe($orderDiscount);
})->with([
    'kasus QA' => ['4', ['1', '1', '1', '1', '1', '1', '1', '1', '2']],
    'subtotal kecil' => ['2', ['1', '1', '1']],
    'subtotal kecil berurutan naik' => ['5', ['1', '2', '3', '1']],
    'diskon sama dengan subtotal penuh' => ['10', ['3', '3', '4']],
    'diskon nol' => ['0', ['1000', '2000']],
    'satu invoice' => ['777777', ['5000000']],
    'nilai besar tidak habis dibagi' => ['1000001', ['3333333', '1', '6666667', '7']],
]);

test('penagihan bertahap menghasilkan bagian diskon yang sama dengan prorata sekaligus', function () {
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

test('prorata menolak diskon melebihi subtotal PO atau tagihan kumulatif melebihi subtotal PO', function (string $orderDiscount, string $invoiceSubtotal, string $previouslyInvoicedSubtotal) {
    (new DocumentCalculator)->discountShareForInvoice($orderDiscount, '300', $invoiceSubtotal, $previouslyInvoicedSubtotal);
})->with([
    'diskon melebihi subtotal PO' => ['301', '100', '0'],
    'tagihan kumulatif melebihi subtotal PO' => ['100', '101', '200'],
])->throws(InvalidArgumentException::class);

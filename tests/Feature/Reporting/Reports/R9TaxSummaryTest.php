<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R9\TaxFilter;
use App\Domains\Reporting\Reports\R9\TaxSummaryQuery;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->query = new TaxSummaryQuery;
    $this->customerA = Customer::factory()->create(['company_name' => 'PT Alpha (master)']);
    $this->customerB = Customer::factory()->create(['company_name' => 'PT Beta']);

    // Qualifying: issued with VAT only, partially paid with both taxes, closed with income tax 23 only.
    $this->vatOnly = r9Invoice($this->customerA, 'issued', '2026-12-01', dpp: 1_000_000, vat: [11, 110_000]);
    $this->both = r9Invoice($this->customerA, 'partiallyPaid', '2026-12-15', dpp: 2_000_000, vat: [11, 220_000], pph: [2, 40_000]);
    $this->pphOnly = r9Invoice($this->customerB, 'closed', '2026-12-31', dpp: 500_000, pph: [2, 10_000]);

    // Not in the summary: draft and voided invoices, even in the period and with tax.
    Invoice::factory()->create(['purchase_order_id' => PurchaseOrder::factory()->issued()->create(['customer_id' => $this->customerA->id])->id, 'document_date' => '2026-12-10', 'vat_rate' => 11, 'vat_amount' => 999]);
    r9Invoice($this->customerA, 'voided', '2026-12-10', dpp: 7_000_000, vat: [11, 770_000]);
});

/**
 * @param  array{0: int, 1: int}|null  $vat  rate and amount
 * @param  array{0: int, 1: int}|null  $pph  rate and amount
 */
function r9Invoice(Customer $customer, string $state, string $date, int $dpp, ?array $vat = null, ?array $pph = null): Invoice
{
    return Invoice::factory()->{$state}()->create([
        'purchase_order_id' => PurchaseOrder::factory()->issued()->create(['customer_id' => $customer->id])->id,
        'document_date' => $date,
        'dpp' => $dpp,
        'customer_snapshot' => ['company_name' => $customer->company_name.' snapshot', 'npwp' => '01.234.567.8-901.000'],
        'vat_rate' => $vat[0] ?? null, 'vat_amount' => $vat[1] ?? 0,
        'income_tax23_rate' => $pph[0] ?? null, 'income_tax23_amount' => $pph[1] ?? 0,
    ]);
}

/**
 * @return list<array<string, mixed>>
 */
function r9Rows(TaxSummaryQuery $query, mixed ...$filters): array
{
    return $query->query(...$filters)->get()->map(fn (object $row): array => $query->present($row))->all();
}

test('R9 lists issued, partially paid and closed invoices, never draft or voided ones', function () {
    $rows = r9Rows($this->query);

    expect(array_column($rows, 'invoice_number'))->toBe([$this->vatOnly->number, $this->both->number, $this->pphOnly->number])
        ->and($rows[1])->toMatchArray(['invoice_date' => '2026-12-15', 'dpp' => 2_000_000, 'vat_amount' => 220_000, 'income_tax23_amount' => 40_000])
        ->and((float) $rows[1]['vat_rate'])->toBe(11.0)->and((float) $rows[1]['income_tax23_rate'])->toBe(2.0)
        ->and($rows[0]['income_tax23_rate'])->toBeNull();
});

test('R9 takes the customer name and NPWP from the invoice snapshot', function () {
    $row = r9Rows($this->query)[0];

    expect($row['customer'])->toBe('PT Alpha (master) snapshot')->and($row['npwp'])->toBe('01.234.567.8-901.000');

    $this->customerA->update(['company_name' => 'PT Renamed']);
    expect(r9Rows($this->query)[0]['customer'])->toBe('PT Alpha (master) snapshot');
});

test('R9 total equals the sum of the rows', function () {
    $rows = r9Rows($this->query);
    $totals = $this->query->totals();

    expect($totals)->toBe(['invoices' => 3, 'dpp' => 3_500_000, 'vat' => 330_000, 'income_tax23' => 50_000])
        ->and($totals['dpp'])->toBe(array_sum(array_column($rows, 'dpp')))
        ->and($totals['vat'])->toBe(array_sum(array_column($rows, 'vat_amount')))
        ->and($totals['income_tax23'])->toBe(array_sum(array_column($rows, 'income_tax23_amount')));
});

test('R9 filters by tax type', function () {
    expect(array_column(r9Rows($this->query, filter: TaxFilter::WithVat), 'invoice_number'))->toBe([$this->vatOnly->number, $this->both->number])
        ->and(array_column(r9Rows($this->query, filter: TaxFilter::WithIncomeTax23), 'invoice_number'))->toBe([$this->both->number, $this->pphOnly->number])
        ->and($this->query->totals(filter: TaxFilter::WithVat))->toBe(['invoices' => 2, 'dpp' => 3_000_000, 'vat' => 330_000, 'income_tax23' => 40_000])
        ->and($this->query->totals(filter: TaxFilter::All)['invoices'])->toBe(3);
});

test('R9 period borders are inclusive on the invoice date', function (string $from, string $to, int $count) {
    $period = new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

    expect(r9Rows($this->query, $period))->toHaveCount($count)->and($this->query->totals($period)['invoices'])->toBe($count);
})->with([
    'whole month' => ['2026-12-01', '2026-12-31', 3],
    'first day only' => ['2026-12-01', '2026-12-01', 1],
    'last day only' => ['2026-12-31', '2026-12-31', 1],
    'inside only' => ['2026-12-02', '2026-12-30', 1],
    'outside' => ['2027-01-01', '2027-01-31', 0],
]);

test('R9 filters by customer', function () {
    expect(array_column(r9Rows($this->query, customerId: $this->customerB->id), 'invoice_number'))->toBe([$this->pphOnly->number])
        ->and($this->query->totals(customerId: $this->customerA->id)['invoices'])->toBe(2);
});

test('R9 reads the rows and the totals with a fixed number of queries', function () {
    foreach (range(1, 5) as $day) {
        r9Invoice($this->customerA, 'issued', '2026-12-0'.$day, 1_000, vat: [11, 110]);
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    r9Rows($this->query);
    $this->query->totals();

    expect($queries)->toBe(2);
});

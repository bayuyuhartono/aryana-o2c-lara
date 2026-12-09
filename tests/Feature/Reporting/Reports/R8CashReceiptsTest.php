<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R8\CashReceiptsQuery;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->query = new CashReceiptsQuery;
    $this->customerA = Customer::factory()->create(['company_name' => 'PT Alpha']);
    $this->customerB = Customer::factory()->create(['company_name' => 'PT Beta']);
    $this->invoiceA = Invoice::factory()->issued()->create(['purchase_order_id' => PurchaseOrder::factory()->issued()->create(['customer_id' => $this->customerA->id])->id]);
    $this->invoiceB = Invoice::factory()->issued()->create(['purchase_order_id' => PurchaseOrder::factory()->issued()->create(['customer_id' => $this->customerB->id])->id]);

    // Qualifying (verified): 100k transfer on 12-05 and 250k cash on 12-20 for A; 75k giro on 12-31 for B.
    $this->first = r8Payment($this->invoiceA, 'verified', '2026-12-05', 100_000, PaymentMethod::Transfer, 'TRF-1');
    $this->second = r8Payment($this->invoiceA, 'verified', '2026-12-20', 250_000, PaymentMethod::Cash);
    $this->third = r8Payment($this->invoiceB, 'verified', '2026-12-31', 75_000, PaymentMethod::Giro, 'GR-9');

    // Not cash: pending, rejected and voided payments on the same dates.
    r8Payment($this->invoiceA, 'pending', '2026-12-05', 1_000);
    r8Payment($this->invoiceA, 'rejected', '2026-12-05', 2_000);
    r8Payment($this->invoiceA, 'voided', '2026-12-05', 4_000);
});

function r8Payment(Invoice $invoice, string $state, string $date, int $amount, PaymentMethod $method = PaymentMethod::Transfer, ?string $reference = null): Payment
{
    $factory = $state === 'pending' ? Payment::factory() : Payment::factory()->{$state}();

    return $factory->create([
        'invoice_id' => $invoice->id, 'payment_date' => $date, 'amount' => $amount, 'method' => $method, 'reference' => $reference,
    ]);
}

/**
 * @return list<array<string, mixed>>
 */
function r8Rows(CashReceiptsQuery $query, mixed ...$filters): array
{
    return $query->query(...$filters)->get()->map(fn (object $row): array => $query->present($row))->all();
}

test('R8 lists only verified payments that are not voided', function () {
    $rows = r8Rows($this->query);

    expect(array_column($rows, 'amount'))->toBe([100_000, 250_000, 75_000])
        ->and(array_column($rows, 'receipt_number'))->toBe([$this->first->receipt_number, $this->second->receipt_number, $this->third->receipt_number])
        ->and($rows[0])->toMatchArray(['payment_date' => '2026-12-05', 'invoice_number' => $this->invoiceA->number, 'customer' => 'PT Alpha', 'method' => PaymentMethod::Transfer->label(), 'reference' => 'TRF-1'])
        ->and($rows[1]['reference'])->toBeNull();
});

test('R8 uses the payment date, not the verification date', function () {
    $late = r8Payment($this->invoiceA, 'verified', '2026-11-15', 9_000);
    $late->forceFill(['verified_at' => '2026-12-15 09:00:00'])->save();

    $period = new DateRange(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    expect(array_column(r8Rows($this->query, $period), 'receipt_number'))->not->toContain($late->receipt_number)
        ->and(array_column(r8Rows($this->query, new DateRange(CarbonImmutable::parse('2026-11-15'), CarbonImmutable::parse('2026-11-15'))), 'receipt_number'))->toBe([$late->receipt_number]);
});

test('R8 total equals the sum of the rows and the method subtotals add up to it', function () {
    $rows = r8Rows($this->query);
    $totals = $this->query->totals();
    $byMethod = $this->query->totalsByMethod();

    expect($totals)->toBe(['payments' => 3, 'amount' => 425_000])
        ->and($totals['amount'])->toBe(array_sum(array_column($rows, 'amount')))
        ->and($byMethod)->toBe([
            'cash' => ['payments' => 1, 'amount' => 250_000],
            'giro' => ['payments' => 1, 'amount' => 75_000],
            'transfer' => ['payments' => 1, 'amount' => 100_000],
        ])
        ->and(array_sum(array_column($byMethod, 'amount')))->toBe($totals['amount']);
});

test('R8 period borders are inclusive on the payment date', function (string $from, string $to, array $expected) {
    $period = new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

    expect(array_column(r8Rows($this->query, $period), 'amount'))->toBe($expected)
        ->and($this->query->totals($period)['amount'])->toBe(array_sum($expected));
})->with([
    'whole month' => ['2026-12-05', '2026-12-31', [100_000, 250_000, 75_000]],
    'first day' => ['2026-12-05', '2026-12-05', [100_000]],
    'last day' => ['2026-12-31', '2026-12-31', [75_000]],
    'between' => ['2026-12-06', '2026-12-19', []],
]);

test('R8 filters by customer and by method', function () {
    expect(array_column(r8Rows($this->query, customerId: $this->customerB->id), 'amount'))->toBe([75_000])
        ->and(array_column(r8Rows($this->query, method: PaymentMethod::Cash), 'amount'))->toBe([250_000])
        ->and($this->query->totals(method: PaymentMethod::Transfer))->toBe(['payments' => 1, 'amount' => 100_000])
        ->and($this->query->totalsByMethod(customerId: $this->customerA->id))->toHaveKeys(['transfer', 'cash'])->not->toHaveKey('giro');
});

test('R8 an empty result gives zero totals', function () {
    $period = new DateRange(CarbonImmutable::parse('2020-01-01'), CarbonImmutable::parse('2020-01-31'));

    expect($this->query->totals($period))->toBe(['payments' => 0, 'amount' => 0])->and($this->query->totalsByMethod($period))->toBe([]);
});

test('R8 reads the rows and the totals with a fixed number of queries', function () {
    foreach (range(1, 5) as $day) {
        r8Payment($this->invoiceA, 'verified', '2026-12-1'.$day, 1_000);
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    r8Rows($this->query);
    $this->query->totals();
    $this->query->totalsByMethod();

    expect($queries)->toBe(3);
});

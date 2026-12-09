<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R7\ReceivablesAgingQuery;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->asOf = CarbonImmutable::parse('2026-12-31');
    $this->query = new ReceivablesAgingQuery;
    $this->customerA = Customer::factory()->create(['company_name' => 'PT Alpha']);
    $this->customerB = Customer::factory()->create(['company_name' => 'PT Beta']);
});

/**
 * An invoice of a customer, due the given number of days before the as-of date (negative = still to come).
 */
function r7Invoice(Customer $customer, string $state, int $daysOverdue, int $paid = 0, string $invoiceDate = '2026-11-01'): Invoice
{
    $due = CarbonImmutable::parse('2026-12-31')->subDays($daysOverdue)->toDateString();
    $po = PurchaseOrder::factory()->issued()->create(['customer_id' => $customer->id]);

    return Invoice::factory()->{$state}()->dueOn($due)->create([
        'purchase_order_id' => $po->id, 'document_date' => $invoiceDate, 'paid_amount' => $paid,
    ]);
}

/**
 * @return array<string, array<string, mixed>> rows keyed by invoice number
 */
function r7Rows(ReceivablesAgingQuery $query, mixed ...$filters): array
{
    return $query->query(...$filters)->get()->map(fn (object $row): array => $query->present($row, $filters['asOf'] ?? null))->keyBy('invoice_number')->all();
}

test('R7 lists only issued and partially paid invoices that still have a remaining amount', function () {
    $issued = r7Invoice($this->customerA, 'issued', 10);
    $partial = r7Invoice($this->customerA, 'issued', 10, paid: 100_000);
    $partial->forceFill(['status' => 'partially_paid'])->save();

    r7Invoice($this->customerA, 'closed', 10);
    r7Invoice($this->customerA, 'voided', 10);
    Invoice::factory()->create(['purchase_order_id' => PurchaseOrder::factory()->issued()->create(['customer_id' => $this->customerA->id])->id]);

    $rows = r7Rows($this->query, asOf: $this->asOf);

    expect($rows)->toHaveCount(2)->and(array_keys($rows))->toContain($issued->number, $partial->number)
        ->and($rows[$issued->number])->toMatchArray(['amount_due' => 400_000, 'paid_amount' => 0, 'remaining' => 400_000])
        ->and($rows[$partial->number])->toMatchArray(['paid_amount' => 100_000, 'remaining' => 300_000]);
});

test('R7 puts the remaining amount in the right bucket at the borders', function (int $daysOverdue, string $bucket) {
    $invoice = r7Invoice($this->customerA, 'issued', $daysOverdue, paid: 100_000);

    $row = r7Rows($this->query, asOf: $this->asOf)[$invoice->number];

    $empty = array_fill_keys(['not_due', 'days_1_30', 'days_31_60', 'over_60'], 0);
    expect(array_intersect_key($row, $empty))->toBe([...$empty, $bucket => 300_000]);
})->with([
    'due in the future' => [-5, 'not_due'],
    'due on the as-of date (0 days)' => [0, 'not_due'],
    '1 day late' => [1, 'days_1_30'],
    '30 days late' => [30, 'days_1_30'],
    '31 days late' => [31, 'days_31_60'],
    '60 days late' => [60, 'days_31_60'],
    '61 days late' => [61, 'over_60'],
    '400 days late' => [400, 'over_60'],
]);

test('R7 total and bucket totals equal the sum of the rows', function () {
    r7Invoice($this->customerA, 'issued', -3);
    r7Invoice($this->customerA, 'issued', 1, paid: 100_000);
    r7Invoice($this->customerB, 'issued', 31);
    r7Invoice($this->customerB, 'issued', 90, paid: 250_000);

    $rows = array_values(r7Rows($this->query, asOf: $this->asOf));
    $totals = $this->query->totals($this->asOf);

    expect($totals)->toBe(['invoices' => 4, 'remaining' => 400_000 + 300_000 + 400_000 + 150_000, 'not_due' => 400_000, 'days_1_30' => 300_000, 'days_31_60' => 400_000, 'over_60' => 150_000]);

    foreach (['remaining', 'not_due', 'days_1_30', 'days_31_60', 'over_60'] as $column) {
        expect($totals[$column])->toBe(array_sum(array_column($rows, $column)));
    }

    expect($totals['remaining'])->toBe($totals['not_due'] + $totals['days_1_30'] + $totals['days_31_60'] + $totals['over_60']);
});

test('R7 shows the days overdue and none for an invoice that is not due yet', function () {
    $late = r7Invoice($this->customerA, 'issued', 12);
    $early = r7Invoice($this->customerA, 'issued', -4);

    $rows = r7Rows($this->query, asOf: $this->asOf);

    expect($rows[$late->number]['days_overdue'])->toBe(12)->and($rows[$early->number]['days_overdue'])->toBe(0);
});

test('R7 follows the as-of date', function () {
    $invoice = r7Invoice($this->customerA, 'issued', 0);

    expect(r7Rows($this->query, asOf: $this->asOf)[$invoice->number]['not_due'])->toBe(400_000);

    $later = $this->asOf->addDays(31);
    $row = r7Rows($this->query, asOf: $later)[$invoice->number];
    expect($row)->toMatchArray(['not_due' => 0, 'days_31_60' => 400_000, 'days_overdue' => 31]);
});

test('R7 filters by customer and by the invoice date period (inclusive)', function () {
    $a = r7Invoice($this->customerA, 'issued', 5, invoiceDate: '2026-11-01');
    $b = r7Invoice($this->customerB, 'issued', 5, invoiceDate: '2026-11-30');

    expect(array_keys(r7Rows($this->query, asOf: $this->asOf, customerId: $this->customerB->id)))->toBe([$b->number]);

    $period = fn (string $from, string $to) => new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    expect(array_keys(r7Rows($this->query, asOf: $this->asOf, period: $period('2026-11-01', '2026-11-01'))))->toBe([$a->number])
        ->and(array_keys(r7Rows($this->query, asOf: $this->asOf, period: $period('2026-11-30', '2026-11-30'))))->toBe([$b->number])
        ->and(r7Rows($this->query, asOf: $this->asOf, period: $period('2026-11-02', '2026-11-29')))->toBe([])
        ->and($this->query->totals($this->asOf, period: $period('2026-11-01', '2026-11-30'))['invoices'])->toBe(2);
});

test('R7 reads the rows and the totals with a fixed number of queries', function () {
    foreach (range(1, 5) as $days) {
        r7Invoice($this->customerA, 'issued', $days * 20);
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    r7Rows($this->query, asOf: $this->asOf);
    $this->query->totals($this->asOf);

    expect($queries)->toBe(2);
});

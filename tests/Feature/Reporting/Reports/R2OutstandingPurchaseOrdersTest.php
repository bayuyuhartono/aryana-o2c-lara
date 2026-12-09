<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R2\OutstandingPurchaseOrdersQuery;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-10 10:00:00');
    $this->query = new OutstandingPurchaseOrdersQuery;
    $this->customerA = Customer::factory()->create(['company_name' => 'PT Alpha']);
    $this->customerB = Customer::factory()->create(['company_name' => 'PT Beta']);

    // Qualifying: issued with quantity left. A: 10 ordered, 4 delivered. C: revision 2, nothing delivered.
    $this->poA = PurchaseOrder::factory()->issued()->withProgress(delivered: 4)->create(['number' => 'PO-ACM/2026/12/001', 'document_date' => '2026-12-05', 'customer_id' => $this->customerA->id]);
    $this->poC = PurchaseOrder::factory()->issued()->create(['number' => 'PO-ACM/2026/12/003', 'revision' => 2, 'document_date' => '2026-12-31', 'customer_id' => $this->customerB->id]);

    // Not qualifying: fully delivered, and every other status even though quantity is left.
    PurchaseOrder::factory()->issued()->withProgress(delivered: 10)->create(['document_date' => '2026-12-05']);
    PurchaseOrder::factory()->create(['document_date' => '2026-12-05']);
    PurchaseOrder::factory()->closed()->create(['document_date' => '2026-12-05']);
    PurchaseOrder::factory()->voided()->create(['document_date' => '2026-12-05']);
});

/**
 * @return list<array<string, mixed>>
 */
function r2Rows(OutstandingPurchaseOrdersQuery $query, mixed ...$filters): array
{
    return $query->query(...$filters)->get()->map(fn (object $row): array => $query->present($row))->all();
}

test('R2 lists only the lines of issued orders that still have quantity to deliver', function () {
    $rows = r2Rows($this->query);

    expect(array_column($rows, 'po_number'))->toBe(['PO-ACM/2026/12/001', 'PO-ACM/2026/12/003-REV2'])
        ->and(array_column($rows, 'remaining'))->toBe([6, 10])
        ->and($rows[0])->toMatchArray(['customer' => 'PT Alpha', 'ordered' => 10, 'delivered' => 4, 'remaining' => 6, 'po_date' => '2026-12-05']);
});

test('R2 gives one row per line and skips the lines that are fully delivered', function () {
    $order = PurchaseOrder::factory()->issued()->withProgress(delivered: 10)->create(['document_date' => '2026-12-06']);
    $order->items()->create([
        'product_id' => Product::factory()->create()->id, 'product_code' => 'X-2', 'product_name' => 'Second line', 'quantity' => 5, 'unit_price' => 1,
        'line_subtotal' => 5, 'position' => 2,
    ])->forceFill(['delivered_quantity' => 1])->save();

    $rows = r2Rows($this->query, new DateRange(CarbonImmutable::parse('2026-12-06'), CarbonImmutable::parse('2026-12-06')));

    expect($rows)->toHaveCount(1)->and($rows[0])->toMatchArray(['product_code' => 'X-2', 'ordered' => 5, 'delivered' => 1, 'remaining' => 4]);
});

test('R2 total equals the sum of the rows', function () {
    $totals = $this->query->totals();
    $rows = r2Rows($this->query);

    expect($totals)->toBe(['lines' => 2, 'ordered' => 20, 'delivered' => 4, 'remaining' => 16])
        ->and($totals['ordered'])->toBe(array_sum(array_column($rows, 'ordered')))
        ->and($totals['delivered'])->toBe(array_sum(array_column($rows, 'delivered')))
        ->and($totals['remaining'])->toBe(array_sum(array_column($rows, 'remaining')));
});

test('R2 period borders are inclusive on the order date', function (string $from, string $to, array $expected) {
    $period = new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

    expect(array_column(r2Rows($this->query, $period), 'remaining'))->toBe($expected)
        ->and($this->query->totals($period)['remaining'])->toBe(array_sum($expected));
})->with([
    'both days included' => ['2026-12-05', '2026-12-31', [6, 10]],
    'first day only' => ['2026-12-05', '2026-12-05', [6]],
    'last day only' => ['2026-12-31', '2026-12-31', [10]],
    'one day before and after' => ['2026-12-06', '2026-12-30', []],
]);

test('R2 filters by customer and by product', function () {
    expect(array_column(r2Rows($this->query, customerId: $this->customerB->id), 'po_number'))->toBe(['PO-ACM/2026/12/003-REV2'])
        ->and($this->query->totals(customerId: $this->customerA->id)['remaining'])->toBe(6);

    $productId = $this->poA->items()->first()->product_id;
    expect(array_column(r2Rows($this->query, productId: $productId), 'po_number'))->toBe(['PO-ACM/2026/12/001'])
        ->and(r2Rows($this->query, productId: 999999))->toBe([]);
});

test('R2 age is counted in days from the order date to today', function () {
    $rows = r2Rows($this->query);

    expect(array_column($rows, 'age_days'))->toBe([5, 0 + (int) CarbonImmutable::parse('2026-12-31')->diffInDays(CarbonImmutable::parse('2026-12-10'), true)]);

    $this->travelTo('2026-12-20 10:00:00');
    expect(r2Rows($this->query)[0]['age_days'])->toBe(15);
});

test('R2 reads the rows and the totals with a fixed number of queries', function () {
    PurchaseOrder::factory()->count(5)->issued()->create(['document_date' => '2026-12-06']);

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    r2Rows($this->query);
    $this->query->totals();

    expect($queries)->toBe(2);
});

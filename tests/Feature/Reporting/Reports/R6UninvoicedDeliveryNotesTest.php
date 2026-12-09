<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R6\UninvoicedDeliveryNotesQuery;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-10 10:00:00');
    $this->query = new UninvoicedDeliveryNotesQuery;
    $this->customerA = Customer::factory()->create(['company_name' => 'PT Alpha']);
    $this->customerB = Customer::factory()->create(['company_name' => 'PT Beta']);
    $this->poA = PurchaseOrder::factory()->issued()->create(['number' => 'PO-ACM/2026/12/001', 'customer_id' => $this->customerA->id]);
    $this->poB = PurchaseOrder::factory()->issued()->create(['number' => 'PO-ACM/2026/12/002', 'customer_id' => $this->customerB->id]);

    // Qualifying: issued and uninvoiced. The first has 4 + 3 units over two lines.
    $this->first = DeliveryNote::factory()->issued()->create(['number' => 'SJ-ACM/2026/12/001', 'purchase_order_id' => $this->poA->id, 'document_date' => '2026-12-01']);
    // A second line of the same note needs its own order line (one line per order item and note).
    $secondOrderItem = $this->poA->items()->create([
        'product_id' => Product::factory()->create()->id, 'product_code' => 'X-2', 'product_name' => 'Second', 'quantity' => 5, 'unit_price' => 1, 'line_subtotal' => 5, 'position' => 2,
    ]);
    $this->first->items()->create([
        'purchase_order_item_id' => $secondOrderItem->id, 'product_id' => $secondOrderItem->product_id,
        'product_code' => 'X-2', 'product_name' => 'Second', 'quantity' => 3,
    ]);
    $this->second = DeliveryNote::factory()->issued()->create(['number' => 'SJ-ACM/2026/12/002', 'purchase_order_id' => $this->poB->id, 'document_date' => '2026-12-09']);

    // Not qualifying: invoiced, voided and draft notes.
    DeliveryNote::factory()->issued()->invoiced()->create(['purchase_order_id' => $this->poA->id, 'document_date' => '2026-12-01']);
    DeliveryNote::factory()->voided()->create(['purchase_order_id' => $this->poA->id, 'document_date' => '2026-12-01']);
    DeliveryNote::factory()->create(['purchase_order_id' => $this->poA->id, 'document_date' => '2026-12-01']);
});

/**
 * @return list<array<string, mixed>>
 */
function r6Rows(UninvoicedDeliveryNotesQuery $query, mixed ...$filters): array
{
    return $query->query(...$filters)->get()->map(fn (object $row): array => $query->present($row))->all();
}

test('R6 lists only issued and uninvoiced delivery notes', function () {
    $rows = r6Rows($this->query);

    expect(array_column($rows, 'note_number'))->toBe(['SJ-ACM/2026/12/001', 'SJ-ACM/2026/12/002'])
        ->and($rows[0])->toMatchArray(['po_number' => 'PO-ACM/2026/12/001', 'customer' => 'PT Alpha', 'total_quantity' => 7, 'note_date' => '2026-12-01'])
        ->and($rows[1])->toMatchArray(['customer' => 'PT Beta', 'total_quantity' => 4]);
});

test('R6 total equals the sum of the rows', function () {
    $rows = r6Rows($this->query);

    expect($this->query->totals())->toBe(['notes' => 2, 'quantity' => 11])
        ->and($this->query->totals()['quantity'])->toBe(array_sum(array_column($rows, 'total_quantity')))
        ->and($this->query->totals()['notes'])->toBe(count($rows));
});

test('R6 age is counted in days since the delivery note date', function () {
    expect(array_column(r6Rows($this->query), 'age_days'))->toBe([9, 1]);

    $this->travelTo('2026-12-31 10:00:00');
    expect(array_column(r6Rows($this->query), 'age_days'))->toBe([30, 22]);
});

test('R6 period borders are inclusive on the delivery note date', function (string $from, string $to, array $expected) {
    $period = new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

    expect(array_column(r6Rows($this->query, $period), 'note_number'))->toBe($expected)
        ->and($this->query->totals($period)['notes'])->toBe(count($expected));
})->with([
    'both days' => ['2026-12-01', '2026-12-09', ['SJ-ACM/2026/12/001', 'SJ-ACM/2026/12/002']],
    'first only' => ['2026-12-01', '2026-12-01', ['SJ-ACM/2026/12/001']],
    'last only' => ['2026-12-09', '2026-12-09', ['SJ-ACM/2026/12/002']],
    'between' => ['2026-12-02', '2026-12-08', []],
]);

test('R6 filters by customer', function () {
    expect(array_column(r6Rows($this->query, customerId: $this->customerB->id), 'note_number'))->toBe(['SJ-ACM/2026/12/002'])
        ->and($this->query->totals(customerId: $this->customerA->id))->toBe(['notes' => 1, 'quantity' => 7]);
});

test('R6 shows the revision suffix of the order', function () {
    $this->poB->forceFill(['revision' => 1])->save();

    expect(r6Rows($this->query)[1]['po_number'])->toBe('PO-ACM/2026/12/002-REV1');
});

test('R6 reads the rows and the totals with a fixed number of queries', function () {
    DeliveryNote::factory()->count(5)->issued()->create(['purchase_order_id' => $this->poA->id]);

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    r6Rows($this->query);
    $this->query->totals();

    expect($queries)->toBe(3);
});

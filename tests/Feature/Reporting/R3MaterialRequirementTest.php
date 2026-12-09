<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R3\MaterialRequirementReport;
use App\Domains\Reporting\Support\DateRange;
use App\Domains\Reporting\Support\ReportCriteria;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
});

function r3Criteria(array $overrides = []): ReportCriteria
{
    return new ReportCriteria(
        range: new DateRange(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')),
        customerId: $overrides['customer'] ?? null,
        productId: $overrides['product'] ?? null,
    );
}

function r3Material(string $name, int $price, string $code = 'M'): Material
{
    $material = Material::factory()->create(['name' => $name, 'code' => $code]);
    $material->forceFill(['latest_price' => $price])->save();

    return $material;
}

/**
 * Issued purchase order with one line (quantity ordered, delivered) whose BOM snapshot lists the given materials.
 *
 * @param  array<int, string>  $bom  material id => quantity per unit
 */
function r3Order(array $bom, int $quantity = 10, int $delivered = 0, string $status = 'issued', string $date = '2026-03-10', ?Customer $customer = null, ?Product $product = null): PurchaseOrder
{
    $factory = PurchaseOrder::factory();
    $factory = $status === 'draft' ? $factory : $factory->{$status}();
    $order = $factory->create(array_filter([
        'document_date' => $date,
        'customer_id' => $customer?->id,
    ]));

    $item = $order->items()->firstOrFail();
    $item->forceFill(['quantity' => $quantity, 'delivered_quantity' => $delivered] + ($product ? ['product_id' => $product->id] : []))->save();

    foreach ($bom as $materialId => $perUnit) {
        $material = Material::query()->findOrFail($materialId);
        $item->materials()->create([
            'material_id' => $material->id, 'material_code' => $material->code, 'material_name' => $material->name,
            'unit' => $material->unit->value, 'quantity_per_unit' => $perUnit, 'unit_price' => $material->latest_price,
        ]);
    }

    return $order;
}

function r3Rows(array $overrides = []): array
{
    return collect(iterator_to_array((new MaterialRequirementReport)->rows(r3Criteria($overrides)), false))->keyBy(fn (array $row) => $row['material'])->all();
}

test('R3 sums total and remaining need per material across issued orders only', function () {
    $steel = r3Material('Steel', 10_000, 'STL');
    $paint = r3Material('Paint', 5_000, 'PNT');

    r3Order([$steel->id => '2.5', $paint->id => '0.1'], quantity: 10, delivered: 4);
    r3Order([$steel->id => '1'], quantity: 20, delivered: 0);
    r3Order([$steel->id => '100'], status: 'closed');
    r3Order([$steel->id => '100'], status: 'voided');
    r3Order([$steel->id => '100'], status: 'draft');

    $rows = r3Rows();

    expect($rows)->toHaveCount(2)
        ->and($rows['STL – Steel'])->toMatchArray(['total_need' => '45.0000', 'remaining_need' => '35.0000', 'latest_price' => 10_000, 'estimated_cost' => 350_000])
        ->and($rows['PNT – Paint'])->toMatchArray(['total_need' => '1.0000', 'remaining_need' => '0.6000', 'estimated_cost' => 3_000]);
});

test('R3 rounds the remaining cost half up per row', function (string $perUnit, int $price, int $expected) {
    $material = r3Material('Resin', $price, 'RSN');
    r3Order([$material->id => $perUnit], quantity: 1);

    expect(r3Rows()['RSN – Resin']['estimated_cost'])->toBe($expected);
})->with([
    'exactly .5 rounds up' => ['0.5', 1, 1],
    'below .5 rounds down' => ['0.4999', 1, 0],
    'above .5 rounds up' => ['1.0001', 5_000, 5_001],
    'larger half' => ['2.5', 3, 8],
]);

test('R3 total is the sum of the per-row rounded costs, not a rounded sum', function () {
    $a = r3Material('Aaa', 1, 'A');
    $b = r3Material('Bbb', 1, 'B');
    r3Order([$a->id => '0.5', $b->id => '0.5'], quantity: 1);

    expect(r3Rows())->toHaveCount(2)
        ->and((new MaterialRequirementReport)->totals(r3Criteria()))->toBe(['estimated_cost' => 2]);
});

test('R3 period boundaries are inclusive and customer and product filters work', function () {
    $material = r3Material('Steel', 1_000, 'STL');
    $customer = Customer::factory()->create();
    $product = Product::factory()->create();

    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        r3Order([$material->id => '1'], quantity: 1, date: $date);
    }

    expect(r3Rows()['STL – Steel']['total_need'])->toBe('2.0000');

    r3Order([$material->id => '1'], quantity: 7, customer: $customer);
    r3Order([$material->id => '1'], quantity: 9, product: $product);

    expect(r3Rows(['customer' => $customer->id])['STL – Steel']['total_need'])->toBe('7.0000')
        ->and(r3Rows(['product' => $product->id])['STL – Steel']['total_need'])->toBe('9.0000');
});

test('R3 page renders decimals in Indonesian format and the estimated total', function () {
    $material = r3Material('Steel', 10_000, 'STL');
    r3Order([$material->id => '2.5'], quantity: 3);

    $this->actingAs(User::factory()->create()->assignRole(DefaultRole::Ppic->value))
        ->get(route('reports.show', ['key' => 'material-requirement', 'from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertOk()
        ->assertSee('STL – Steel')
        ->assertSee('7,5')
        ->assertSee('Rp 75.000');
});

test('R3 runs a bounded number of queries', function () {
    $material = r3Material('Steel', 10_000, 'STL');
    foreach (range(1, 5) as $index) {
        r3Order([$material->id => '1'], date: '2026-03-1'.$index);
    }
    $user = User::factory()->create()->assignRole(DefaultRole::Ppic->value);

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('reports.show', ['key' => 'material-requirement', 'from' => '2026-03-01', 'to' => '2026-03-31']))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
});

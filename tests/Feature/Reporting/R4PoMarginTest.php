<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R4\PoMarginReport;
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

function r4Criteria(?int $customerId = null, ?string $status = null): ReportCriteria
{
    return new ReportCriteria(
        range: new DateRange(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')),
        customerId: $customerId,
        status: $status,
    );
}

function r4Order(string $state, int $subtotal, int $discount, int $cost, string $date = '2026-03-10', ?Customer $customer = null): PurchaseOrder
{
    $factory = PurchaseOrder::factory();

    return ($state === 'draft' ? $factory : $factory->{$state}())->create(array_filter([
        'document_date' => $date,
        'customer_id' => $customer?->id,
        'subtotal' => $subtotal,
        'discount_amount' => $discount,
        'grand_total' => $subtotal + 1,
        'material_cost_total' => $cost,
    ], fn ($value) => $value !== null));
}

function r4Rows(?int $customerId = null, ?string $status = null): array
{
    return iterator_to_array((new PoMarginReport)->rows(r4Criteria($customerId, $status)), false);
}

test('R4 includes issued and closed orders only and computes sales value, cost and margin', function () {
    r4Order('issued', 1_000_000, 100_000, 600_000);
    r4Order('closed', 500_000, 0, 200_000, '2026-03-11');
    r4Order('draft', 9_000_000, 0, 1);
    r4Order('voided', 9_000_000, 0, 1);

    $rows = r4Rows();

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['sales_value' => 900_000, 'cost' => 600_000, 'margin' => 300_000])
        ->and($rows[0]['margin_percent'])->toEqualWithDelta(300_000 / 900_000 * 100, 0.0001)
        ->and($rows[1])->toMatchArray(['sales_value' => 500_000, 'cost' => 200_000, 'margin' => 300_000])
        ->and($rows[1]['margin_percent'])->toEqualWithDelta(60.0, 0.0001);
});

test('R4 sales value ignores tax: it is subtotal minus discount, not the grand total', function () {
    r4Order('issued', 1_000_000, 250_000, 0);

    expect(r4Rows()[0]['sales_value'])->toBe(750_000);
});

test('R4 shows a negative margin and a dash for margin percent when sales value is zero', function () {
    r4Order('issued', 100_000, 0, 150_000);
    r4Order('issued', 0, 0, 40_000, '2026-03-12');

    $rows = r4Rows();

    expect($rows[0]['margin'])->toBe(-50_000)
        ->and($rows[0]['margin_percent'])->toEqualWithDelta(-50.0, 0.0001)
        ->and($rows[1]['margin'])->toBe(-40_000)
        ->and($rows[1]['margin_percent'])->toBeNull();
});

test('R4 period boundaries are inclusive and customer and status filters work', function () {
    $customer = Customer::factory()->create();

    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        r4Order('issued', 100_000, 0, 0, $date);
    }

    expect(r4Rows())->toHaveCount(2);

    r4Order('issued', 100_000, 0, 0, customer: $customer);
    r4Order('closed', 100_000, 0, 0, customer: $customer);

    expect(r4Rows($customer->id))->toHaveCount(2)
        ->and(r4Rows($customer->id, 'closed'))->toHaveCount(1)
        ->and(r4Rows(null, 'closed'))->toHaveCount(1);
});

test('R4 totals equal the sum of the rows and the total margin percent derives from them', function () {
    r4Order('issued', 1_000_000, 0, 700_000);
    r4Order('closed', 1_000_000, 0, 500_000, '2026-03-11');

    $rows = r4Rows();
    $totals = (new PoMarginReport)->totals(r4Criteria());

    expect($totals['sales_value'])->toBe(array_sum(array_column($rows, 'sales_value')))
        ->and($totals['cost'])->toBe(array_sum(array_column($rows, 'cost')))
        ->and($totals['margin'])->toBe(800_000)
        ->and($totals['margin_percent'])->toEqualWithDelta(40.0, 0.0001);
});

test('R4 page shows year-over-year totals', function () {
    r4Order('issued', 1_500_000, 0, 0);
    r4Order('issued', 1_000_000, 0, 0, '2025-03-10');

    $this->actingAs(User::factory()->create()->assignRole(DefaultRole::Management->value))
        ->get(route('reports.show', ['key' => 'po-margin', 'from' => '2026-03-01', 'to' => '2026-03-31', 'compare' => 1]))
        ->assertOk()
        ->assertSee('Rp 1.500.000')
        ->assertSee('Rp 1.000.000')
        ->assertSee('+50,0%');
});

test('R4 rejects an unknown status filter and runs a bounded number of queries', function () {
    foreach (range(1, 5) as $day) {
        r4Order('issued', 100_000, 0, 10_000, '2026-03-0'.$day);
    }
    $user = User::factory()->create()->assignRole(DefaultRole::Management->value);

    $this->actingAs($user)->get(route('reports.show', ['key' => 'po-margin', 'status' => 'draft']))
        ->assertSessionHasErrors('status');

    DB::enableQueryLog();
    $this->get(route('reports.show', ['key' => 'po-margin', 'from' => '2026-03-01', 'to' => '2026-03-31', 'compare' => 1]))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
});

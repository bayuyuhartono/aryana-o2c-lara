<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Reporting\Reports\R1\SalesConversionReport;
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

function r1Criteria(string $groupBy = 'customer', string $from = '2026-03-01', string $to = '2026-03-31'): ReportCriteria
{
    return new ReportCriteria(
        range: new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to)),
        groupBy: $groupBy,
    );
}

function r1Quotation(Customer $customer, QuotationStatus $status, int $total, string $date = '2026-03-10'): Quotation
{
    return Quotation::factory()->create([
        'customer_id' => $customer->id,
        'document_date' => $date,
        'status' => $status,
        'number' => 'QT-R1/'.fake()->unique()->numerify('#####'),
        'grand_total' => $total,
    ]);
}

function r1Rows(string $groupBy = 'customer'): array
{
    return collect(iterator_to_array((new SalesConversionReport)->rows(r1Criteria($groupBy)), false))->keyBy('label')->all();
}

test('R1 groups by customer with sent and converted quotations, win rates and issued PO value', function () {
    $acme = Customer::factory()->create(['company_name' => 'PT Acme']);
    $beta = Customer::factory()->create(['company_name' => 'PT Beta']);

    r1Quotation($acme, QuotationStatus::Sent, 1_000_000);
    r1Quotation($acme, QuotationStatus::Approved, 2_000_000);
    r1Quotation($acme, QuotationStatus::Converted, 3_000_000);
    r1Quotation($acme, QuotationStatus::Rejected, 4_000_000);
    r1Quotation($acme, QuotationStatus::Expired, 500_000);
    r1Quotation($acme, QuotationStatus::Draft, 9_000_000);
    r1Quotation($acme, QuotationStatus::Voided, 9_000_000);
    r1Quotation($beta, QuotationStatus::Sent, 700_000);

    PurchaseOrder::factory()->issued()->create(['customer_id' => $acme->id, 'document_date' => '2026-03-12', 'grand_total' => 6_000_000]);
    PurchaseOrder::factory()->closed()->create(['customer_id' => $acme->id, 'document_date' => '2026-03-13', 'grand_total' => 1_500_000]);
    PurchaseOrder::factory()->create(['customer_id' => $acme->id, 'document_date' => '2026-03-12', 'grand_total' => 8_000_000]);
    PurchaseOrder::factory()->voided()->create(['customer_id' => $acme->id, 'document_date' => '2026-03-12', 'grand_total' => 8_000_000]);

    $rows = r1Rows();

    expect($rows)->toHaveCount(2)
        ->and($rows['PT Acme'])->toMatchArray([
            'sent_count' => 5, 'sent_value' => 10_500_000,
            'converted_count' => 1, 'converted_value' => 3_000_000,
            'po_value' => 7_500_000,
        ])
        ->and($rows['PT Acme']['win_rate_count'])->toEqualWithDelta(20.0, 0.0001)
        ->and($rows['PT Acme']['win_rate_value'])->toEqualWithDelta(3_000_000 / 10_500_000 * 100, 0.0001)
        ->and($rows['PT Beta'])->toMatchArray(['sent_count' => 1, 'converted_count' => 0, 'po_value' => 0])
        ->and($rows['PT Beta']['win_rate_count'])->toEqualWithDelta(0.0, 0.0001);
});

test('R1 shows PO value for a customer without quotations and a dash for its win rate', function () {
    $gamma = Customer::factory()->create(['company_name' => 'PT Gamma']);
    PurchaseOrder::factory()->issued()->create(['customer_id' => $gamma->id, 'document_date' => '2026-03-12', 'grand_total' => 2_000_000]);

    $rows = r1Rows();

    expect($rows['PT Gamma'])->toMatchArray(['sent_count' => 0, 'po_value' => 2_000_000, 'win_rate_count' => null, 'win_rate_value' => null]);
});

test('R1 period boundaries are inclusive for quotations and purchase orders', function () {
    $customer = Customer::factory()->create(['company_name' => 'PT Edge']);

    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        r1Quotation($customer, QuotationStatus::Sent, 1_000_000, $date);
        PurchaseOrder::factory()->issued()->create(['customer_id' => $customer->id, 'document_date' => $date, 'grand_total' => 100_000]);
    }

    expect(r1Rows()['PT Edge'])->toMatchArray(['sent_count' => 2, 'po_value' => 200_000]);
});

test('R1 groups by product using item line subtotals', function () {
    $customer = Customer::factory()->create();
    $widget = Product::factory()->create(['code' => 'WGT', 'name' => 'Widget']);

    $sent = r1Quotation($customer, QuotationStatus::Sent, 1_000_000);
    $converted = r1Quotation($customer, QuotationStatus::Converted, 1_000_000);
    $draft = r1Quotation($customer, QuotationStatus::Draft, 1_000_000);

    foreach ([[$sent, 400_000], [$converted, 600_000], [$draft, 999_999]] as [$quotation, $subtotal]) {
        $quotation->items()->create(['product_id' => $widget->id, 'product_code' => 'WGT', 'product_name' => 'Widget', 'quantity' => 1, 'unit_price' => $subtotal, 'line_subtotal' => $subtotal, 'position' => 2]);
    }

    $order = PurchaseOrder::factory()->issued()->create(['customer_id' => $customer->id, 'document_date' => '2026-03-12']);
    $order->items()->create(['product_id' => $widget->id, 'product_code' => 'WGT', 'product_name' => 'Widget', 'quantity' => 3, 'unit_price' => 50_000, 'line_subtotal' => 150_000, 'position' => 2]);

    $row = r1Rows('product')['WGT – Widget'];

    expect($row)->toMatchArray(['sent_count' => 2, 'sent_value' => 1_000_000, 'converted_count' => 1, 'converted_value' => 600_000, 'po_value' => 150_000])
        ->and($row['win_rate_count'])->toEqualWithDelta(50.0, 0.0001)
        ->and($row['win_rate_value'])->toEqualWithDelta(60.0, 0.0001);
});

test('R1 groups by month', function () {
    $customer = Customer::factory()->create();
    r1Quotation($customer, QuotationStatus::Sent, 1_000_000, '2026-03-05');
    r1Quotation($customer, QuotationStatus::Converted, 2_000_000, '2026-04-20');
    PurchaseOrder::factory()->issued()->create(['customer_id' => $customer->id, 'document_date' => '2026-04-21', 'grand_total' => 900_000]);

    $rows = collect(iterator_to_array((new SalesConversionReport)->rows(r1Criteria('month', '2026-03-01', '2026-04-30')), false))->keyBy('label');

    expect($rows->keys()->all())->toBe(['2026-03', '2026-04'])
        ->and($rows['2026-03']['sent_value'])->toBe(1_000_000)
        ->and($rows['2026-04'])->toMatchArray(['sent_count' => 1, 'converted_count' => 1, 'po_value' => 900_000]);
});

test('R1 totals equal the sum of the rows and win rates come from the totals', function () {
    $acme = Customer::factory()->create(['company_name' => 'PT Acme']);
    $beta = Customer::factory()->create(['company_name' => 'PT Beta']);
    r1Quotation($acme, QuotationStatus::Converted, 3_000_000);
    r1Quotation($beta, QuotationStatus::Sent, 1_000_000);
    PurchaseOrder::factory()->issued()->create(['customer_id' => $beta->id, 'document_date' => '2026-03-12', 'grand_total' => 500_000]);

    $report = new SalesConversionReport;
    $totals = $report->totals(r1Criteria());
    $rows = iterator_to_array($report->rows(r1Criteria()), false);

    foreach (['sent_count', 'sent_value', 'converted_count', 'converted_value', 'po_value'] as $key) {
        expect($totals[$key])->toBe((int) array_sum(array_column($rows, $key)));
    }

    expect($totals['win_rate_count'])->toEqualWithDelta(50.0, 0.0001)
        ->and($totals['win_rate_value'])->toEqualWithDelta(75.0, 0.0001);
});

test('R1 page shows formatted values and year-over-year totals', function () {
    $customer = Customer::factory()->create(['company_name' => 'PT Acme']);
    r1Quotation($customer, QuotationStatus::Sent, 1_500_000);
    r1Quotation($customer, QuotationStatus::Sent, 1_000_000, '2025-03-10');

    $this->actingAs(User::factory()->create()->assignRole(DefaultRole::Management->value))
        ->get(route('reports.show', ['key' => 'sales-conversion', 'from' => '2026-03-01', 'to' => '2026-03-31', 'compare' => 1]))
        ->assertOk()
        ->assertSee('PT Acme')
        ->assertSee('Rp 1.500.000')
        ->assertSee('Rp 1.000.000')
        ->assertSee('+50,0%');
});

test('R1 rejects an unknown grouping and is listed under Sales', function () {
    $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);

    $this->actingAs($user)->get(route('reports.show', ['key' => 'sales-conversion', 'group_by' => 'bogus']))
        ->assertRedirect(route('reports.show', 'sales-conversion'))
        ->assertSessionHasErrors('group_by');

    $this->get(route('reports.index'))->assertSee('Ringkasan penjualan &amp; konversi', false);
});

test('R1 runs a bounded number of queries for every grouping', function (string $groupBy) {
    $customer = Customer::factory()->create();
    r1Quotation($customer, QuotationStatus::Sent, 1_000_000);
    $user = User::factory()->create()->assignRole(DefaultRole::Management->value);

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('reports.show', ['key' => 'sales-conversion', 'group_by' => $groupBy, 'compare' => 1]))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
})->with(['customer', 'product', 'month']);

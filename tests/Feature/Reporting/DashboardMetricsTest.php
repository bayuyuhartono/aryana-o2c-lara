<?php

use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Reporting\Actions\CalculateDashboardMetrics;
use App\Domains\Reporting\Data\DashboardSnapshot;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function marchRange(): DateRange
{
    return new DateRange(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'));
}

function metricsFor(DateRange $range): DashboardSnapshot
{
    return app(CalculateDashboardMetrics::class)->handle($range);
}

test('quotation total counts every quotation that was sent and ignores drafts and voided ones', function () {
    foreach (['sent', 'approved', 'rejected', 'expired'] as $state) {
        Quotation::factory()->{$state}()->create(['document_date' => '2026-03-10']);
    }
    Quotation::factory()->create(['document_date' => '2026-03-10', 'status' => 'converted', 'number' => 'QT-X/1', 'grand_total' => 500_000]);
    Quotation::factory()->create(['document_date' => '2026-03-10']);
    Quotation::factory()->voided()->create(['document_date' => '2026-03-10']);

    $snapshot = metricsFor(marchRange());

    expect($snapshot->quotationCount)->toBe(5)
        ->and($snapshot->quotationTotal)->toBe(4_500_000)
        ->and($snapshot->pipelineQuotations)->toBe(5);
});

test('range boundaries are inclusive and documents outside the range are ignored', function () {
    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        Quotation::factory()->sent()->create(['document_date' => $date]);
    }

    expect(metricsFor(marchRange())->quotationCount)->toBe(2);
});

test('active orders are issued orders only', function () {
    PurchaseOrder::factory()->issued()->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->issued()->create(['document_date' => '2026-03-06', 'grand_total' => 250_000]);
    PurchaseOrder::factory()->closed()->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->voided()->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->issued()->create(['document_date' => '2026-05-05']);

    $snapshot = metricsFor(marchRange());

    expect($snapshot->activeOrderCount)->toBe(2)
        ->and($snapshot->activeOrderTotal)->toBe(1_250_000)
        ->and($snapshot->pipelineOrders)->toBe(3)
        ->and($snapshot->pipelineClosedOrders)->toBe(1);
});

test('delivered and remaining quantity cover issued and closed orders only', function () {
    PurchaseOrder::factory()->issued()->withProgress(delivered: 4)->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->closed()->withProgress(delivered: 10)->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->voided()->withProgress(delivered: 3)->create(['document_date' => '2026-03-05']);
    PurchaseOrder::factory()->issued()->withProgress(delivered: 7)->create(['document_date' => '2026-06-05']);

    $snapshot = metricsFor(marchRange());

    expect($snapshot->deliveredQuantity)->toBe(14)
        ->and($snapshot->remainingQuantity)->toBe(6);
});

test('only issued delivery notes count in the pipeline', function () {
    DeliveryNote::factory()->issued()->create(['document_date' => '2026-03-05']);
    DeliveryNote::factory()->issued()->create(['document_date' => '2026-03-31']);
    DeliveryNote::factory()->create(['document_date' => '2026-03-05']);
    DeliveryNote::factory()->voided()->create(['document_date' => '2026-03-05']);
    DeliveryNote::factory()->issued()->create(['document_date' => '2026-04-05']);

    expect(metricsFor(marchRange())->pipelineDeliveryNotes)->toBe(2);
});

test('outstanding invoices split into overdue and not yet due, and closed ones are revenue', function () {
    $yesterday = today()->subDay()->toDateString();
    $tomorrow = today()->addDay()->toDateString();

    Invoice::factory()->issued()->dueOn($yesterday)->create(['document_date' => '2026-03-05']);
    Invoice::factory()->issued()->paid(100_000)->dueOn($yesterday)->create(['document_date' => '2026-03-05']);
    Invoice::factory()->issued()->dueOn($tomorrow)->create(['document_date' => '2026-03-05', 'amount_due' => 300_000]);
    Invoice::factory()->closed()->create(['document_date' => '2026-03-05']);
    Invoice::factory()->create(['document_date' => '2026-03-05']);
    Invoice::factory()->voided()->create(['document_date' => '2026-03-05']);
    Invoice::factory()->issued()->dueOn($yesterday)->create(['document_date' => '2026-04-05']);

    $snapshot = metricsFor(marchRange());

    expect($snapshot->outstandingInvoiceCount)->toBe(3)
        ->and($snapshot->outstandingAmount)->toBe(400_000 + 300_000 + 300_000)
        ->and($snapshot->overdueInvoiceCount)->toBe(2)
        ->and($snapshot->overdueAmount)->toBe(700_000)
        ->and($snapshot->paidRevenue)->toBe(400_000)
        ->and($snapshot->pipelineInvoices)->toBe(4);
});

test('an empty period gives zeros', function () {
    $snapshot = metricsFor(marchRange());

    expect($snapshot->comparableValues())->each->toBe(0)
        ->and($snapshot->pipelineOrders)->toBe(0);
});

test('metrics for one period run a fixed number of queries', function () {
    Invoice::factory()->issued()->count(3)->create(['document_date' => '2026-03-05']);

    DB::enableQueryLog();
    metricsFor(marchRange());

    expect(DB::getQueryLog())->toHaveCount(5);
});

test('the year-ago range shifts by one year and 29 February becomes 28 February', function () {
    $leap = new DateRange(CarbonImmutable::parse('2028-02-29'), CarbonImmutable::parse('2028-03-15'));
    $previous = $leap->yearAgo();

    expect($previous->from->toDateString())->toBe('2027-02-28')
        ->and($previous->to->toDateString())->toBe('2027-03-15');
});

test('a range cannot end before it starts', function () {
    new DateRange(CarbonImmutable::parse('2026-03-02'), CarbonImmutable::parse('2026-03-01'));
})->throws(InvalidArgumentException::class);

test('an invoice due exactly today is outstanding but not overdue, and a partially paid one counts its remainder', function () {
    Invoice::factory()->issued()->dueOn(today()->toDateString())->create(['document_date' => '2026-03-05']);
    Invoice::factory()->issued()->paid(150_000)->state(['status' => InvoiceDocumentStatus::PartiallyPaid])->dueOn(today()->toDateString())->create(['document_date' => '2026-03-05']);
    Invoice::factory()->issued()->paid(150_000)->state(['status' => InvoiceDocumentStatus::PartiallyPaid])->dueOn(today()->subDay()->toDateString())->create(['document_date' => '2026-03-05']);

    $snapshot = metricsFor(marchRange());

    expect($snapshot->outstandingInvoiceCount)->toBe(3)
        ->and($snapshot->outstandingAmount)->toBe(400_000 + 250_000 + 250_000)
        ->and($snapshot->overdueInvoiceCount)->toBe(1)
        ->and($snapshot->overdueAmount)->toBe(250_000);
});

test('invoice range boundaries are inclusive', function () {
    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        Invoice::factory()->closed()->create(['document_date' => $date]);
    }

    $snapshot = metricsFor(marchRange());

    expect($snapshot->pipelineInvoices)->toBe(2)
        ->and($snapshot->paidRevenue)->toBe(800_000);
});

test('purchase order range boundaries are inclusive on both ends', function () {
    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        PurchaseOrder::factory()->issued()->withProgress(delivered: 5)->create(['document_date' => $date]);
    }

    $snapshot = metricsFor(marchRange());

    expect($snapshot->activeOrderCount)->toBe(2)
        ->and($snapshot->pipelineOrders)->toBe(2)
        ->and($snapshot->deliveredQuantity)->toBe(10);
});

test('delivery note range boundaries are inclusive on both ends', function () {
    foreach (['2026-02-28', '2026-03-01', '2026-03-31', '2026-04-01'] as $date) {
        DeliveryNote::factory()->issued()->create(['document_date' => $date]);
    }

    expect(metricsFor(marchRange())->pipelineDeliveryNotes)->toBe(2);
});

<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
    $this->travelTo('2026-12-10 10:00:00');
    $this->customer = Customer::factory()->create(['company_name' => 'PT Alpha']);
    $this->po = PurchaseOrder::factory()->issued()->withProgress(delivered: 4)->create(['number' => 'PO-ACM/2026/12/001', 'customer_id' => $this->customer->id, 'document_date' => '2026-12-05']);
    $this->invoice = Invoice::factory()->issued()->create([
        'purchase_order_id' => $this->po->id, 'document_date' => '2026-12-01', 'due_date' => '2026-11-20',
        'dpp' => 1_000_000, 'vat_rate' => 11, 'vat_amount' => 110_000, 'income_tax23_rate' => 2, 'income_tax23_amount' => 20_000,
        'customer_snapshot' => ['company_name' => 'PT Alpha', 'npwp' => '01.234.567.8-901.000'],
    ]);
    $this->payment = Payment::factory()->verified()->create(['invoice_id' => $this->invoice->id, 'payment_date' => '2026-12-08', 'amount' => 250_000, 'reference' => 'TRF-77']);
    $this->period = ['from' => '2026-12-01', 'to' => '2026-12-31'];
});

/**
 * Reads an exported spreadsheet back and releases it, so the PhpSpreadsheet objects do not pile up in
 * one worker.
 *
 * @return list<list<mixed>>
 */
function readXlsxCells(TestResponse $response): array
{
    $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $cells = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);

    $spreadsheet->disconnectWorksheets();
    unset($spreadsheet, $response);
    gc_collect_cycles();

    return $cells;
}

afterEach(fn () => gc_collect_cycles());

function financeUser(?DefaultRole $role): User
{
    $user = User::factory()->create();

    return $role ? $user->assignRole($role->value) : $user;
}

/**
 * Every finance/logistics report with a value that must appear on its page and in its export.
 */
dataset('finance reports', [
    'R2 outstanding PO' => ['outstanding-po', 'PO-ACM/2026/12/001'],
    'R6 uninvoiced delivery notes' => ['uninvoiced-delivery-notes', null],
    'R7 receivables aging' => ['receivables-aging', null],
    'R8 cash receipts' => ['cash-receipts', 'TRF-77'],
    'R9 tax summary' => ['tax-summary', '01.234.567.8-901.000'],
]);

test('every finance report is registered and listed under its group', function () {
    $this->actingAs(financeUser(DefaultRole::Management))->get(route('reports.index'))->assertOk()
        ->assertSee('Pengiriman & Penagihan')->assertSee('Pajak')
        ->assertSee('PO Outstanding (Sisa Kirim)')->assertSee('Surat Jalan Belum Ditagih')->assertSee('Piutang &amp; Aging', false)
        ->assertSee('Penerimaan Kas &amp; Kwitansi', false)->assertSee('Rekap PPN &amp; PPh 23', false);
});

test('the report pages open for report.read and are forbidden without it', function (string $key) {
    $this->actingAs(financeUser(null))->get(route('reports.show', ['key' => $key] + $this->period))->assertForbidden();
    $this->actingAs(financeUser(DefaultRole::Management))->get(route('reports.show', ['key' => $key] + $this->period))->assertOk();
})->with(['outstanding-po', 'uninvoiced-delivery-notes', 'receivables-aging', 'cash-receipts', 'tax-summary']);

test('the report pages show the data for a normal filter', function (string $key, ?string $expected) {
    $response = $this->actingAs(financeUser(DefaultRole::Management))->get(route('reports.show', ['key' => $key] + $this->period))->assertOk();

    if ($expected !== null) {
        $response->assertSee($expected);
    }
})->with('finance reports');

test('R7 the page shows the as-of note and the overdue amount in the right bucket', function () {
    $this->actingAs(financeUser(DefaultRole::Management))
        ->get(route('reports.show', ['key' => 'receivables-aging', 'as_of' => '2026-12-10']))
        ->assertOk()
        ->assertSee('Dihitung dari status pembayaran invoice saat ini')
        ->assertSee($this->invoice->number)
        ->assertSee('Rp 400.000');
});

test('R8 year-over-year compares the cash received with the same period last year', function () {
    Payment::factory()->verified()->create(['invoice_id' => $this->invoice->id, 'payment_date' => '2025-12-08', 'amount' => 100_000]);

    $this->actingAs(financeUser(DefaultRole::Management))
        ->get(route('reports.show', ['key' => 'cash-receipts', 'compare' => 1] + $this->period))
        ->assertOk()->assertSee('Tahun lalu')->assertSee('Rp 100.000')->assertSee('+150,0%');
});

test('R9 year-over-year is available and the tax type filter works', function () {
    $this->actingAs(financeUser(DefaultRole::Finance))
        ->get(route('reports.show', ['key' => 'tax-summary', 'compare' => 1, 'tax_type' => 'vat'] + $this->period))
        ->assertOk()->assertSee('Tahun lalu')->assertSee($this->invoice->number);
});

test('the snapshot reports do not offer year-over-year', function (string $key) {
    $this->actingAs(financeUser(DefaultRole::Management))
        ->get(route('reports.show', ['key' => $key, 'compare' => 1] + $this->period))
        ->assertOk()->assertDontSee('Tahun lalu');
})->with(['outstanding-po', 'uninvoiced-delivery-notes', 'receivables-aging']);

test('invalid filters redirect back with errors instead of a 500', function (string $key, array $query) {
    $this->actingAs(financeUser(DefaultRole::Management))
        ->get(route('reports.show', ['key' => $key] + $query))
        ->assertRedirect(route('reports.show', $key))->assertSessionHasErrors();
})->with([
    'R2 bad customer' => ['outstanding-po', ['customer_id' => 999999]],
    'R2 array product' => ['outstanding-po', ['product_id' => ['1']]],
    'R6 inverted period' => ['uninvoiced-delivery-notes', ['from' => '2026-12-31', 'to' => '2026-12-01']],
    'R7 bad as_of' => ['receivables-aging', ['as_of' => 'tomorrow']],
    'R8 unknown method' => ['cash-receipts', ['payment_method' => 'bitcoin']],
    'R9 unknown tax type' => ['tax-summary', ['tax_type' => 'luxury']],
]);

test('every finance report exports a spreadsheet that reads back, and a landscape PDF', function (string $key, ?string $expected) {
    $user = financeUser(DefaultRole::Management);
    $xlsx = $this->actingAs($user)->get(route('reports.export', ['key' => $key, 'format' => 'xlsx'] + $this->period))->assertOk();

    expect($xlsx->headers->get('content-type'))->toContain('spreadsheetml.sheet');
    $cells = readXlsxCells($xlsx);
    expect($cells[0][0])->not->toBeEmpty()->and($cells[1][0])->not->toBeEmpty();

    if ($expected !== null) {
        expect(collect($cells)->flatten()->contains($expected))->toBeTrue();
    }

    $pdf = $this->actingAs($user)->get(route('reports.export', ['key' => $key, 'format' => 'pdf'] + $this->period))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');
})->with('finance reports');

test('R8 the spreadsheet keeps rupiah as numbers and the total row adds up', function () {
    Payment::factory()->verified()->create(['invoice_id' => $this->invoice->id, 'payment_date' => '2026-12-09', 'amount' => 50_000]);

    $xlsx = $this->actingAs(financeUser(DefaultRole::Management))->get(route('reports.export', ['key' => 'cash-receipts', 'format' => 'xlsx'] + $this->period));
    $cells = readXlsxCells($xlsx);
    $total = collect($cells)->first(fn (array $row) => $row[0] === 'Total');

    $subtotals = collect($cells)->keyBy(0);

    expect($total[6])->toBe(300_000)
        ->and(collect($cells)->firstWhere(6, 250_000))->not->toBeNull()
        ->and($subtotals->has('Per metode pembayaran'))->toBeTrue()
        ->and($subtotals['Bank transfer'][1] ?? $subtotals['Transfer bank'][1])->toBe(300_000);
});

test('R9 the spreadsheet carries VAT and income tax 23 percentages and amounts', function () {
    $xlsx = $this->actingAs(financeUser(DefaultRole::Management))->get(route('reports.export', ['key' => 'tax-summary', 'format' => 'xlsx'] + $this->period));
    $cells = readXlsxCells($xlsx);
    $row = collect($cells)->first(fn (array $row) => $row[0] === $this->invoice->number);
    $total = collect($cells)->first(fn (array $row) => $row[0] === 'Total');

    expect($row[4])->toBe(1_000_000)->and($row[5])->toBe(0.11)->and($row[6])->toBe(110_000)->and($row[7])->toBe(0.02)->and($row[8])->toBe(20_000)
        ->and($total[4])->toBe(1_000_000)->and($total[6])->toBe(110_000)->and($total[8])->toBe(20_000);
});

test('exports need report.print: management may export, sales may not', function (string $key) {
    $query = ['key' => $key, 'format' => 'xlsx'] + $this->period;

    $this->actingAs(financeUser(DefaultRole::Sales))->get(route('reports.export', $query))->assertForbidden();
    $this->actingAs(financeUser(DefaultRole::Management))->get(route('reports.export', $query))->assertOk();
})->with(['outstanding-po', 'uninvoiced-delivery-notes', 'receivables-aging', 'cash-receipts', 'tax-summary']);

test('a guest cannot open or export a finance report', function () {
    $this->get(route('reports.show', 'receivables-aging'))->assertRedirect(route('login'));
    $this->get(route('reports.export', ['key' => 'receivables-aging', 'format' => 'xlsx']))->assertRedirect(route('login'));
});

test('the report pages run a bounded number of queries without N+1', function (string $key) {
    foreach (range(1, 12) as $day) {
        $po = PurchaseOrder::factory()->issued()->create(['customer_id' => $this->customer->id, 'document_date' => '2026-12-06']);
        $invoice = Invoice::factory()->issued()->create(['purchase_order_id' => $po->id, 'document_date' => '2026-12-06', 'due_date' => '2026-11-01']);
        Payment::factory()->verified()->create(['invoice_id' => $invoice->id, 'payment_date' => '2026-12-06']);
    }
    $user = financeUser(DefaultRole::Management);

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('reports.show', ['key' => $key] + $this->period))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
})->with(['outstanding-po', 'uninvoiced-delivery-notes', 'receivables-aging', 'cash-receipts', 'tax-summary']);

test('R8 the page shows the subtotal per payment method under the total', function () {
    Payment::factory()->verified()->create(['invoice_id' => $this->invoice->id, 'payment_date' => '2026-12-09', 'amount' => 50_000, 'method' => 'cash']);

    $this->actingAs(financeUser(DefaultRole::Management))
        ->get(route('reports.show', ['key' => 'cash-receipts'] + $this->period))
        ->assertOk()->assertSee('Per metode pembayaran')->assertSeeInOrder(['Tunai', 'Rp 50.000']);

    $this->get(route('reports.show', ['key' => 'cash-receipts', 'from' => '2020-01-01', 'to' => '2020-01-02']))
        ->assertOk()->assertDontSee('Per metode pembayaran');
});

test('finance may export every finance report as xlsx and pdf', function (string $key) {
    $finance = financeUser(DefaultRole::Finance);

    $this->actingAs($finance)->get(route('reports.export', ['key' => $key, 'format' => 'xlsx'] + $this->period))->assertOk();
    expect($this->actingAs($finance)->get(route('reports.export', ['key' => $key, 'format' => 'pdf'] + $this->period))->assertOk()->headers->get('content-type'))->toContain('application/pdf');
})->with(['outstanding-po', 'uninvoiced-delivery-notes', 'receivables-aging', 'cash-receipts', 'tax-summary']);

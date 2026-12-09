<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\ReportRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
    $this->user = User::factory()->create()->assignRole(DefaultRole::Management->value);
});

test('every report page and export works without any filter and raises no PHP deprecation', function (string $format) {
    $this->withoutDeprecationHandling();

    foreach (app(ReportRegistry::class)->all()->keys() as $key) {
        $route = $format === 'screen' ? route('reports.show', $key) : route('reports.export', ['key' => $key, 'format' => $format]);

        $this->actingAs($this->user)->get($route)->assertOk();
        gc_collect_cycles();
    }
})->with(['screen', 'xlsx']);

test('the export file name of the receivables report follows the as-of date, not the period', function () {
    $response = $this->actingAs($this->user)
        ->get(route('reports.export', ['key' => 'receivables-aging', 'format' => 'xlsx', 'as_of' => '2026-05-17']))
        ->assertOk();

    $response->assertDownload('receivables-aging_2026-05-17.xlsx');
    unset($response);
    gc_collect_cycles();
});

test('the export file name of period reports keeps the key and the period', function () {
    $this->actingAs($this->user)
        ->get(route('reports.export', ['key' => 'sales-conversion', 'format' => 'xlsx', 'from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertDownload('sales-conversion_2026-03-01_2026-03-31.xlsx');

    gc_collect_cycles();
});

test('R7 leaves the paid column blank for an unpaid invoice and fills it once something was paid', function () {
    $unpaid = Invoice::factory()->issued()->dueOn('2026-01-10')->create(['purchase_order_id' => PurchaseOrder::factory()->issued()->create()->id, 'document_date' => '2026-01-01']);
    $partial = Invoice::factory()->issued()->paid(100_000)->dueOn('2026-01-10')->create(['purchase_order_id' => PurchaseOrder::factory()->issued()->create()->id, 'document_date' => '2026-01-01']);
    $partial->forceFill(['status' => 'partially_paid'])->save();

    $response = $this->actingAs($this->user)
        ->get(route('reports.export', ['key' => 'receivables-aging', 'format' => 'xlsx', 'as_of' => '2026-02-01']))
        ->assertOk();

    $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $cells = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
    $paidIndex = array_search('Dibayar', array_values(array_filter($cells, fn (array $row): bool => in_array('Dibayar', $row, true)))[0], true);
    $byNumber = collect($cells)->filter(fn (array $row): bool => in_array($row[0], [$unpaid->number, $partial->number], true))->keyBy(0);

    expect($byNumber[$unpaid->number][$paidIndex])->toBeNull()
        ->and($byNumber[$partial->number][$paidIndex])->toBe(100000);

    $spreadsheet->disconnectWorksheets();
    unset($spreadsheet, $response);
    gc_collect_cycles();
});

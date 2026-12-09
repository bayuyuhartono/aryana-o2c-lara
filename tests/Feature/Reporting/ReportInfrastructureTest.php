<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Reporting\Reports\ReportRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Reporting\Fixtures\DatedQuotationReport;
use Tests\Feature\Reporting\Fixtures\QuotationListReport;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
    app()->instance(ReportRegistry::class, new ReportRegistry([new QuotationListReport, new DatedQuotationReport]));
});

function reportUser(?DefaultRole $role = DefaultRole::Management): User
{
    $user = User::factory()->create();

    return $role ? $user->assignRole($role->value) : $user;
}

function march(): array
{
    return ['from' => '2026-03-01', 'to' => '2026-03-31'];
}

test('a guest is sent to the login page', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->get(route('reports.show', 'quotation-list'))->assertRedirect(route('login'));
});

test('without report.read the report pages are forbidden', function () {
    $this->actingAs(reportUser(null));

    $this->get(route('reports.index'))->assertForbidden();
    $this->get(route('reports.show', 'quotation-list'))->assertForbidden();
});

test('the index lists reports under their group', function () {
    $this->actingAs(reportUser())
        ->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Penjualan')
        ->assertSee('Quotation List')
        ->assertSee(route('reports.show', 'quotation-list'), false);
});

test('an unknown report key is a 404', function () {
    $this->actingAs(reportUser())->get(route('reports.show', 'does-not-exist'))->assertNotFound();
});

test('the report page shows rows, a total row and formatted values', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'number' => 'QT-A', 'grand_total' => 1_250_500]);
    Quotation::factory()->sent()->create(['document_date' => '2026-03-11', 'number' => 'QT-B', 'grand_total' => 750_000]);
    Quotation::factory()->sent()->create(['document_date' => '2026-04-11', 'number' => 'QT-OUT']);

    $this->actingAs(reportUser())
        ->get(route('reports.show', ['key' => 'quotation-list'] + march()))
        ->assertOk()
        ->assertSeeInOrder(['QT-A', '10/03/2026', 'Rp 1.250.500', '12,5%', 'QT-B'])
        ->assertDontSee('QT-OUT')
        ->assertSee('Rp 2.000.500');
});

test('the screen paginates at 50 rows and keeps filters in the page links', function () {
    Quotation::factory()->sent()->count(55)->create(['document_date' => '2026-03-10']);

    $response = $this->actingAs(reportUser())->get(route('reports.show', ['key' => 'quotation-list'] + march()))->assertOk();

    expect(substr_count($response->getContent(), '<tr>'))->toBeLessThan(60);
    $response->assertSee('page=2', false)->assertSee('from=2026-03-01', false);
    $this->get(route('reports.show', ['key' => 'quotation-list', 'page' => 2] + march()))->assertOk();
});

test('customer and status filters narrow the rows', function () {
    $customer = Customer::factory()->create();
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'number' => 'QT-MINE', 'customer_id' => $customer->id]);
    Quotation::factory()->approved()->create(['document_date' => '2026-03-10', 'number' => 'QT-APPROVED', 'customer_id' => $customer->id]);
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'number' => 'QT-OTHER']);

    $this->actingAs(reportUser())
        ->get(route('reports.show', ['key' => 'quotation-list', 'customer_id' => $customer->id, 'status' => 'sent'] + march()))
        ->assertSee('QT-MINE')
        ->assertDontSee('QT-APPROVED')
        ->assertDontSee('QT-OTHER');
});

test('year-over-year compares totals only and shows a dash when last year is zero', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'grand_total' => 1_500_000]);
    Quotation::factory()->sent()->create(['document_date' => '2025-03-10', 'grand_total' => 1_000_000]);

    $this->actingAs(reportUser())
        ->get(route('reports.show', ['key' => 'quotation-list', 'compare' => 1] + march()))
        ->assertSee('Tahun lalu')
        ->assertSee('Rp 1.000.000')
        ->assertSee('+50,0%');

    $this->get(route('reports.show', ['key' => 'quotation-list', 'compare' => 1, 'from' => '2024-03-01', 'to' => '2024-03-31']))
        ->assertOk()
        ->assertDontSee('INF');
});

test('invalid filters redirect back with errors instead of a 500', function (array $query) {
    $this->actingAs(reportUser())
        ->get(route('reports.show', ['key' => 'quotation-list'] + $query))
        ->assertRedirect(route('reports.show', 'quotation-list'))
        ->assertSessionHasErrors();
})->with([
    'from after to' => [['from' => '2026-03-31', 'to' => '2026-03-01']],
    'bad date' => [['from' => 'nope']],
    'array date' => [['from' => ['x']]],
    'unknown customer' => [['customer_id' => 999999]],
    'array customer' => [['customer_id' => ['1']]],
    'unknown status' => [['status' => 'nonsense']],
    'array status' => [['status' => ['sent']]],
    'array compare' => [['compare' => ['1']]],
]);

test('filters a report does not declare are ignored', function () {
    $this->actingAs(reportUser())
        ->get(route('reports.show', ['key' => 'quotation-list', 'product_id' => 'junk', 'group_by' => ['x']] + march()))
        ->assertOk();
});

test('the report page runs a bounded number of queries', function () {
    Quotation::factory()->sent()->count(30)->create(['document_date' => '2026-03-10']);
    $user = reportUser();

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('reports.show', ['key' => 'quotation-list', 'compare' => 1] + march()))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
});

test('export buttons follow report.print', function () {
    $sales = reportUser(DefaultRole::Sales);

    $this->actingAs(reportUser())->get(route('reports.show', ['key' => 'quotation-list'] + march()))->assertSee('Export Excel')->assertSee('Export PDF');
    $this->actingAs($sales)->get(route('reports.show', ['key' => 'quotation-list'] + march()))->assertOk()->assertDontSee('Export Excel');
});

test('the Excel export is a real spreadsheet with numeric rupiah, a title block and a total row', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'number' => 'QT-A', 'grand_total' => 1_250_500]);
    Quotation::factory()->sent()->create(['document_date' => '2026-03-11', 'number' => 'QT-B', 'grand_total' => 750_000]);

    $response = $this->actingAs(reportUser())
        ->get(route('reports.export', ['key' => 'quotation-list', 'format' => 'xlsx'] + march()))
        ->assertOk()
        ->assertDownload('quotation-list_2026-03-01_2026-03-31.xlsx');

    expect($response->headers->get('content-type'))->toContain('spreadsheetml.sheet');

    $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $sheet = $spreadsheet->getActiveSheet();
    $cells = $sheet->toArray(null, true, false, false);

    expect($cells[0][0])->toBe('Quotation List')
        ->and($cells[1][0])->toContain('Periode: 01/03/2026 – 31/03/2026');

    $header = array_search('Number', array_column($cells, 0), true);
    expect($cells[$header])->toBe(['Number', 'Date', 'Total', 'Share'])
        ->and($cells[$header + 1][0])->toBe('QT-A')
        ->and($cells[$header + 1][2])->toBe(1250500)
        ->and($cells[$header + 1][3])->toBe(0.125)
        ->and($cells[$header + 2][2])->toBe(750000)
        ->and($cells[$header + 3][0])->toBe('Total')
        ->and($cells[$header + 3][2])->toBe(2000500);

    $rupiahCell = 'C'.($header + 2);
    expect($sheet->getStyle($rupiahCell)->getNumberFormat()->getFormatCode())->toBe('#,##0');

    // PhpSpreadsheet keeps worksheet cycles alive; free them so long single-process runs stay under the memory limit.
    $spreadsheet->disconnectWorksheets();
    unset($sheet, $spreadsheet, $response);
    gc_collect_cycles();
});

test('the PDF export is a landscape PDF download', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10']);

    $response = $this->actingAs(reportUser())
        ->get(route('reports.export', ['key' => 'quotation-list', 'format' => 'pdf'] + march()))
        ->assertOk()
        ->assertDownload('quotation-list_2026-03-01_2026-03-31.pdf');

    expect($response->headers->get('content-type'))->toContain('application/pdf');

    unset($response);
    gc_collect_cycles();
});

test('finance can export both formats because it holds report.print', function (string $format, string $contentType) {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10']);

    $response = $this->actingAs(reportUser(DefaultRole::Finance))
        ->get(route('reports.export', ['key' => 'quotation-list', 'format' => $format] + march()))
        ->assertOk();

    expect($response->headers->get('content-type'))->toContain($contentType);

    unset($response);
    gc_collect_cycles();
})->with([
    'xlsx' => ['xlsx', 'spreadsheetml.sheet'],
    'pdf' => ['pdf', 'application/pdf'],
]);

test('exports need report.print and a valid format', function () {
    $this->actingAs(reportUser(DefaultRole::Sales))
        ->get(route('reports.export', ['key' => 'quotation-list', 'format' => 'xlsx'] + march()))
        ->assertForbidden();

    $this->actingAs(reportUser())
        ->get(route('reports.export', ['key' => 'quotation-list', 'format' => 'csv'] + march()))
        ->assertSessionHasErrors('format');
});

test('the Excel total label is plain text even when the first column is a date', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'number' => 'QT-A', 'grand_total' => 1_250_500]);
    Quotation::factory()->approved()->create(['document_date' => '2026-03-11', 'number' => 'QT-B', 'grand_total' => 750_000]);

    $response = $this->actingAs(reportUser())
        ->get(route('reports.export', ['key' => 'dated-quotations', 'format' => 'xlsx'] + march()))
        ->assertOk();

    $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $sheet = $spreadsheet->getActiveSheet();
    $cells = $sheet->toArray(null, true, false, false);
    $header = array_search('Date', array_column($cells, 0), true);

    expect($cells[$header + 3][0])->toBe('Total')
        ->and($cells[$header + 3][2])->toBe(2000500);

    // Summaries follow the total row after a blank line: title, then label => value rows with number formats.
    expect($cells[$header + 5][0])->toBe('Per status')
        ->and($cells[$header + 6])->toMatchArray(['Sent', 1250500])
        ->and($cells[$header + 7])->toMatchArray(['Approved', 750000])
        ->and($cells[$header + 10][1])->toBe(2)
        ->and($sheet->getStyle('B'.($header + 7 + 1))->getNumberFormat()->getFormatCode())->toBe('#,##0');

    $spreadsheet->disconnectWorksheets();
    unset($sheet, $spreadsheet, $response);
    gc_collect_cycles();
});

test('the PDF export renders the total label and the summaries for a date-first report', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10']);

    $this->actingAs(reportUser())
        ->get(route('reports.export', ['key' => 'dated-quotations', 'format' => 'pdf'] + march()))
        ->assertOk()
        ->assertDownload('dated-quotations_2026-03-01_2026-03-31.pdf');

    gc_collect_cycles();
});

test('the screen shows summaries below the total row, formatted by their type', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10']);

    $this->actingAs(reportUser())
        ->get(route('reports.show', ['key' => 'dated-quotations'] + march()))
        ->assertOk()
        ->assertSeeInOrder(['Total', 'Per status', 'Sent', 'Rp 1.250.500', 'Approved', 'Rp 750.000', 'Counts', 'Documents', '2']);
});

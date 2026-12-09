<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Invoice\Print\BuildInvoicePrintData;
use App\Domains\Shared\Print\CompanyProfile;
use App\Domains\Shared\Support\Terbilang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/InvoiceFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->s = invoiceScenario(['customer_po_number' => 'CUST-PO-77']);
    config([
        'company.name' => 'PT Contoh Maju', 'company.address' => 'Jl. Kop No. 1',
        'company.bank_accounts' => 'BCA 123456789 a.n. PT Contoh|Mandiri 987654321 a.n. PT Contoh',
    ]);
    $this->s['management'] = User::factory()->create()->assignRole(DefaultRole::Management->value);
    $this->invoice = issuedInvoice($this->s, [$this->s['sj1']]);
});

/**
 * The text of a rendered document without markup, styles and scripts.
 */
function printedText(string $view, array $data): string
{
    return preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<style.*?<\/style>|<script.*?<\/script>/s', '', view($view, $data)->render())));
}

test('the dot matrix page shows the invoice, its totals, the amount in words and the bank accounts', function () {
    $response = $this->actingAs($this->s['finance'])->get(route('invoices.print', $this->invoice))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
    $response->assertSee('INVOICE')->assertSee('INV-ACM/2026/12/001')->assertSee('PT Contoh Maju')
        ->assertSee('10/12/2026')->assertSee('24/12/2026')->assertSee('CUST-PO-77')->assertSee($this->s['sj1']->number)
        ->assertSee('4.000.000')->assertSee('36.364')->assertSee('3.963.636')->assertSee('436.000')->assertSee('(11%)', false)
        ->assertSee('4.399.636')->assertSee('79.273')->assertSee('(2%)', false)->assertSee('4.320.363')
        ->assertSee('empat juta tiga ratus dua puluh ribu tiga ratus enam puluh tiga rupiah')
        ->assertSee('BCA 123456789 a.n. PT Contoh')->assertSee('window.print()', false)->assertDontSee('<aside', false)->assertDontSee('DIBATALKAN');
});

test('the A4 mode streams an inline PDF named after the invoice', function () {
    $response = $this->actingAs($this->s['finance'])->get(route('invoices.print', ['invoice' => $this->invoice, 'mode' => 'a4']))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('INV-ACM-2026-12-001.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('an unknown or malformed mode falls back to dot matrix', function (mixed $mode) {
    $response = $this->actingAs($this->s['finance'])->get(route('invoices.print', ['invoice' => $this->invoice, 'mode' => $mode]))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
})->with(['unknown' => 'wide', 'array' => [['a4']]]);

test('the print data carries exactly the invoice columns, and both modes print the same content', function () {
    $data = ['doc' => app(BuildInvoicePrintData::class)->handle($this->invoice)];
    $fresh = $this->invoice->fresh();

    expect($data['doc']['totals'])->toBe([
        'subtotal' => $fresh->subtotal, 'discount' => $fresh->discount_amount, 'dpp' => $fresh->dpp, 'vat_rate' => $fresh->vat_rate, 'vat' => $fresh->vat_amount,
        'total' => $fresh->grand_total, 'income_tax23_rate' => $fresh->income_tax23_rate, 'income_tax23' => $fresh->income_tax23_amount, 'amount_due' => $fresh->amount_due,
    ])->and($data['doc']['in_words'])->toBe(Terbilang::rupiah($fresh->amount_due))
        ->and($data['doc']['items'][0])->toMatchArray(['quantity' => 4, 'unit_price' => 1_000_000, 'line_total' => 4_000_000]);

    foreach (['invoice.print-dot-matrix', 'invoice.print-a4'] as $view) {
        expect(printedText($view, $data))->toContain('INV-ACM/2026/12/001')->toContain('4.399.636')->toContain('4.320.363')->toContain('3.963.636')
            ->toContain('empat juta tiga ratus dua puluh ribu tiga ratus enam puluh tiga rupiah')->toContain('BCA 123456789 a.n. PT Contoh')->toContain($this->s['sj1']->number);
    }
});

test('an invoice without taxes prints no tax rows, and a zero value one says zero rupiah', function () {
    $s = invoiceScenario(['discount_type' => 'percentage', 'discount_value' => '100', 'apply_vat' => false, 'apply_income_tax23' => false]);
    $invoice = issuedInvoice($s, [$s['sj1']]);
    $this->actingAs($s['finance']);

    $this->get(route('invoices.print', $invoice))->assertOk()->assertSee('nol rupiah')->assertSee('Subtotal')->assertSee('Jumlah yang harus dibayar')
        ->assertDontSee('PPN')->assertDontSee('PPh 23');

    foreach (['invoice.print-dot-matrix', 'invoice.print-a4'] as $view) {
        expect(printedText($view, ['doc' => app(BuildInvoicePrintData::class)->handle($invoice)]))->not->toContain('PPN')->not->toContain('PPh 23')->toContain('nol rupiah');
    }
});

test('an invoice with both taxes prints both rows with their rates', function () {
    $text = printedText('invoice.print-a4', ['doc' => app(BuildInvoicePrintData::class)->handle($this->invoice)]);

    expect($text)->toContain('PPN (11%)')->toContain('PPh 23 (2%)')->toContain('-79.273');
});

test('a voided invoice is printed with the cancelled mark and its reason, in both modes', function () {
    $voided = app(VoidInvoice::class)->handle($this->invoice, $this->s['finance'], 'Wrong price');
    $this->actingAs($this->s['finance']);

    $this->get(route('invoices.print', $voided))->assertOk()->assertSee('DIBATALKAN')->assertSee('Wrong price');
    expect(printedText('invoice.print-a4', ['doc' => app(BuildInvoicePrintData::class)->handle($voided)]))->toContain('DIBATALKAN')->toContain('Wrong price')
        ->and($this->get(route('invoices.print', ['invoice' => $voided, 'mode' => 'a4']))->headers->get('Content-Type'))->toContain('application/pdf');
});

test('a draft invoice cannot be printed and has no print buttons', function () {
    $draft = invoiceDraft($this->s, [$this->s['sj2']]);
    $this->actingAs($this->s['finance']);

    $this->get(route('invoices.print', $draft))->assertForbidden();
    $this->get(route('invoices.print', ['invoice' => $draft, 'mode' => 'a4']))->assertForbidden();
    $this->get(route('invoices.show', $draft))->assertOk()->assertDontSee(route('invoices.print', $draft));
});

test('issued, partially paid and closed invoices can be printed', function (string $state, InvoiceDocumentStatus $status) {
    $invoice = Invoice::factory()->{$state}()->create();

    expect($invoice->status)->toBe($status);
    $this->actingAs($this->s['finance'])->get(route('invoices.print', $invoice))->assertOk()
        ->assertSee($invoice->number);
    expect($this->get(route('invoices.print', ['invoice' => $invoice, 'mode' => 'a4']))->headers->get('Content-Type'))->toContain('application/pdf');
})->with([
    'issued' => ['issued', InvoiceDocumentStatus::Issued],
    'partially paid' => ['partiallyPaid', InvoiceDocumentStatus::PartiallyPaid],
    'closed' => ['closed', InvoiceDocumentStatus::Closed],
]);

test('the print buttons show on an issued invoice for finance', function () {
    $this->actingAs($this->s['finance'])->get(route('invoices.show', $this->invoice))->assertSee('Cetak Dot Matrix')->assertSee('Cetak PDF (A4)')
        ->assertSee(route('invoices.print', ['invoice' => $this->invoice, 'mode' => 'a4']));
});

test('only roles with invoice.print can print', function (string $key, bool $allowed) {
    $this->actingAs($this->s[$key]);

    $this->get(route('invoices.print', $this->invoice))->assertStatus($allowed ? 200 : 403);
    $this->get(route('invoices.print', ['invoice' => $this->invoice, 'mode' => 'a4']))->assertStatus($allowed ? 200 : 403);

    if (! $allowed && $key !== 'ppic') {
        $this->get(route('invoices.show', $this->invoice))->assertDontSee('Cetak Dot Matrix');
    }
})->with([
    'finance' => ['finance', true],
    'sales' => ['sales', false],
    'management' => ['management', false],
    'ppic' => ['ppic', false],
]);

test('guests are sent to login', function () {
    $this->get(route('invoices.print', $this->invoice))->assertRedirect(route('login'));
});

test('the company logo is resolved from a path relative to the project root', function () {
    config(['company.logo_path' => 'resources/images/company-logo.png']);

    expect(CompanyProfile::toArray()['logo_path'])->toBe(base_path('resources/images/company-logo.png'));
});

test('an absolute logo path keeps working', function () {
    $absolute = base_path('resources/images/company-logo.png');
    config(['company.logo_path' => $absolute]);

    expect(CompanyProfile::toArray()['logo_path'])->toBe($absolute);
});

test('a missing or empty logo file means no logo and no error', function (string $path) {
    config(['company.logo_path' => $path]);
    $doc = app(BuildInvoicePrintData::class)->handle($this->invoice);

    expect(CompanyProfile::toArray()['logo_path'])->toBe('')
        ->and(view('invoice.print-a4', ['doc' => $doc])->render())->not->toContain('<img');
})->with(['missing relative' => 'resources/images/nope.png', 'missing absolute' => '/no/such/logo.png', 'empty' => '']);

test('the A4 page carries the logo image and the dot matrix page never does', function () {
    config(['company.logo_path' => 'resources/images/company-logo.png']);
    $doc = app(BuildInvoicePrintData::class)->handle($this->invoice);

    expect(view('invoice.print-a4', ['doc' => $doc])->render())->toContain('<img src="'.base_path('resources/images/company-logo.png').'"')
        ->and(view('invoice.print-dot-matrix', ['doc' => $doc])->render())->not->toContain('<img')->not->toContain('company-logo');
});

test('.env.example documents the dummy letterhead and the logo path', function () {
    $example = file_get_contents(base_path('.env.example'));

    expect($example)->toContain('COMPANY_NAME="PT Anugerah Cipta Mandiri"')
        ->toContain('COMPANY_LOGO_PATH=resources/images/company-logo.png')
        ->and(file_exists(base_path('resources/images/company-logo.png')))->toBeTrue();
});

test('document numbers in the A4 meta block never wrap, while long names and addresses still can', function () {
    $this->invoice->forceFill(['customer_snapshot' => [...$this->invoice->customer_snapshot, 'company_name' => str_repeat('PT Nama Perusahaan Sangat Panjang ', 4)]])->save();
    $html = view('invoice.print-a4', ['doc' => app(BuildInvoicePrintData::class)->handle($this->invoice->fresh())])->render();

    expect($html)->toContain('<td class="nowrap">INV-ACM/2026/12/001</td>')
        ->toContain('<td class="nowrap">'.$this->s['order']->number.'</td>')
        ->toContain('<span class="nowrap">'.$this->s['sj1']->number.'</span>')
        ->toContain('.nowrap { white-space: nowrap; }')
        ->and(preg_match('/<td class="nowrap">[^<]*Sangat Panjang/', $html))->toBe(0);
});

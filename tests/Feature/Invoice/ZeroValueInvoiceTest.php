<?php

use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Invoice\Actions\ResolveInvoicePaymentStatus;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/InvoiceFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    // A 100% discount: every invoice has an amount due of 0.
    $this->s = invoiceScenario(['discount_type' => 'percentage', 'discount_value' => '100']);
});

test('the payment status is decided by one function: settled first, then partial, then issued', function (int $paid, int $due, InvoiceDocumentStatus $expected) {
    expect(app(ResolveInvoicePaymentStatus::class)->handle($paid, $due))->toBe($expected);
})->with([
    'nothing to pay' => [0, 0, InvoiceDocumentStatus::Closed],
    'unpaid' => [0, 1_000, InvoiceDocumentStatus::Issued],
    'partly paid' => [400, 1_000, InvoiceDocumentStatus::PartiallyPaid],
    'fully paid' => [1_000, 1_000, InvoiceDocumentStatus::Closed],
]);

test('an invoice with nothing to pay is closed when it is issued, with an audit entry and no open invoice', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($invoice->fresh())->status->toBe(InvoiceDocumentStatus::Closed)->amount_due->toBe(0)->grand_total->toBe(0)->number->toBe('INV-ACM/2026/12/001')
        ->and($this->s['order']->fresh()->open_invoice_count)->toBe(0)
        ->and(Activity::query()->forSubject($invoice)->forEvent('closed')->sole()->attribute_changes['attributes']['status'])->toBe('closed')
        ->and($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Invoiced);
});

test('when everything is delivered and invoiced, the order of zero-value invoices closes', function () {
    issuedInvoice($this->s, [$this->s['sj1']]);
    expect($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);

    issuedInvoice($this->s, [$this->s['sj2'], $this->s['sj3']]);

    expect($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Closed);
});

test('voiding a zero-value invoice puts the delivery notes back and reopens the order', function () {
    issuedInvoice($this->s, [$this->s['sj1']]);
    $last = issuedInvoice($this->s, [$this->s['sj2'], $this->s['sj3']]);
    expect($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Closed);

    $voided = app(VoidInvoice::class)->handle($last, $this->s['finance'], 'Wrong');

    expect($voided->status)->toBe(InvoiceDocumentStatus::Voided)
        ->and($this->s['sj2']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)
        ->and($this->s['sj3']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)
        ->and($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);
});

test('a closed invoice that was paid cannot be voided', function () {
    $invoice = Invoice::factory()->closed()->create();

    expect(fn () => app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'x'))->toThrow(InvalidStatusTransition::class)
        ->and($invoice->fresh()->status)->toBe(InvoiceDocumentStatus::Closed);
});

test('a closed zero-value invoice is voidable only while nothing is paid on it', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($invoice->isVoidable())->toBeTrue();

    $invoice->forceFill(['paid_amount' => 1])->save();
    expect($invoice->isVoidable())->toBeFalse()
        ->and(fn () => app(VoidInvoice::class)->handle($invoice->fresh(), $this->s['finance'], 'x'))->toThrow(InvalidStatusTransition::class);
});

test('the invoice page offers no payment for a zero-value invoice but still allows voiding it', function () {
    app()->setLocale('id');
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);
    $this->actingAs($this->s['finance']);

    $this->get(route('invoices.show', $invoice))->assertOk()
        ->assertDontSee(route('payments.create', $invoice))->assertDontSee('Catat Pembayaran')
        ->assertSee('Lunas (Closed)')->assertSee(route('invoices.void', $invoice));

    $this->post(route('payments.store', $invoice), ['payment_date' => '2026-12-10', 'amount' => '1', 'method' => 'cash'])->assertSessionHasErrors('invoice');
    $this->post(route('invoices.void', $invoice), ['void_reason' => 'Wrong'])->assertSessionHas('success');
});

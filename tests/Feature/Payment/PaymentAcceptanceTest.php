<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Actions\RejectPayment;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Actions\VoidPayment;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\VoidPurchaseOrder;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\Terbilang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/PaymentFixtures.php';

uses(RefreshDatabase::class);

/*
 * Acceptance scenarios of docs/qa/fase-7.md. Every test name starts with its scenario id. Data set:
 * order with A 2 x 1,000,000 (VAT 11%, no discount), SJ1 = A 1, SJ2 = A 1, INV1 for SJ1 and INV2 for
 * SJ2, each with an amount due X = 1,110,000. 40% of X is 444,000.
 */
beforeEach(function () {
    $this->s = paymentScenario();
    $this->x = 1_110_000;
});

test('P1 40 percent of INV1 is pending, lowers what can be recorded, and verifying gives a KW number and PartiallyPaid', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 444_000, ['payment_date' => '2027-01-05']);

    expect($payment)->status->toBe(PaymentStatus::Pending)
        ->and(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 666_001)))->toBe(['amount'])
        ->and(pendingPayment($this->s, $this->s['inv1'], 666_000)->amount)->toBe(666_000);

    $verified = app(VerifyPayment::class)->handle($payment, $this->s['finance']);

    expect($verified->receipt_number)->toBe('KW-ACM/2027/01/001')
        ->and($this->s['inv1']->fresh())->status->toBe(InvoiceDocumentStatus::PartiallyPaid)->paid_amount->toBe(444_000);
});

test('P2 paying the rest closes INV1 as paid, and later payments are refused', function () {
    verifiedPayment($this->s, $this->s['inv1'], 444_000);
    verifiedPayment($this->s, $this->s['inv1'], 666_000);
    app()->setLocale('id');

    expect($this->s['inv1']->fresh()->status)->toBe(InvoiceDocumentStatus::Closed)->and($this->s['inv1']->fresh()->status->label())->toBe('Lunas (Closed)')
        ->and(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 1)))->toContain('invoice');
});

test('P3 an amount above what is left is refused, and so is a second pending payment that overshoots', function () {
    expect(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], $this->x + 1)))->toBe(['amount']);

    pendingPayment($this->s, $this->s['inv1'], 800_000);

    expect(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 310_001)))->toBe(['amount'])
        ->and(pendingPayment($this->s, $this->s['inv1'], 310_000)->amount)->toBe(310_000);
});

test('P4 a pending payment forced above what is left is refused at verification and uses no KW number', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 1_000_000);
    $payment->forceFill(['amount' => $this->x + 1])->save();

    expect(paymentErrorKeys(fn () => app(VerifyPayment::class)->handle($payment, $this->s['finance'])))->toBe(['amount'])
        ->and($payment->fresh()->receipt_number)->toBeNull();
    $this->assertDatabaseMissing('document_counters', ['document_type' => 'KW']);
});

test('P5 rejecting needs a reason, gives no KW number and gives the amount back', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 500_000);

    expect(paymentErrorKeys(fn () => app(RejectPayment::class)->handle($payment, $this->s['finance'], '')))->toBe(['rejection_reason']);

    $rejected = app(RejectPayment::class)->handle($payment, $this->s['finance'], 'Wrong account');

    expect($rejected)->status->toBe(PaymentStatus::Rejected)->receipt_number->toBeNull()
        ->and(pendingPayment($this->s, $this->s['inv1'], $this->x)->amount)->toBe($this->x);
    $this->assertDatabaseMissing('document_counters', ['document_type' => 'KW']);
});

test('P6 when INV2 is paid up, the fully delivered and fully invoiced order is closed', function () {
    verifiedPayment($this->s, $this->s['inv1'], $this->x);
    expect($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);

    verifiedPayment($this->s, $this->s['inv2'], $this->x);

    expect($this->s['inv2']->fresh()->status)->toBe(InvoiceDocumentStatus::Closed)->and($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Closed);
});

test('P7 voiding the payment of INV2 reopens the invoice and the order, and the old KW number is not reused', function () {
    verifiedPayment($this->s, $this->s['inv1'], $this->x);
    $payment = verifiedPayment($this->s, $this->s['inv2'], $this->x);
    expect($payment->receipt_number)->toBe('KW-ACM/2026/12/002');

    app(VoidPayment::class)->handle($payment, $this->s['finance'], 'Bounced');

    expect($this->s['inv2']->fresh()->status)->toBe(InvoiceDocumentStatus::Issued)->and($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued)
        ->and(verifiedPayment($this->s, $this->s['inv2'], $this->x)->receipt_number)->toBe('KW-ACM/2026/12/003');
});

test('P8 an order with quantity left to deliver, or a delivery note not invoiced yet, stays issued although every invoice is paid', function () {
    $moreToDeliver = paymentScenario(orderQuantity: 3);
    verifiedPayment($moreToDeliver, $moreToDeliver['inv1'], $this->x);
    verifiedPayment($moreToDeliver, $moreToDeliver['inv2'], $this->x);
    expect($moreToDeliver['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);

    $notInvoiced = paymentScenario(invoiceSecond: false);
    verifiedPayment($notInvoiced, $notInvoiced['inv1'], $this->x);
    expect($notInvoiced['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);
});

test('P9 INV1 with a verified payment cannot be voided; once the payment is voided it can, and the open invoice count changes', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 444_000);
    $voidInvoice = fn () => app(VoidInvoice::class)->handle($this->s['inv1']->fresh(), $this->s['finance'], 'Wrong');

    expect($voidInvoice)->toThrow(InvalidStatusTransition::class)
        ->and($this->s['inv1']->fresh()->status)->toBe(InvoiceDocumentStatus::PartiallyPaid)
        ->and($this->s['order']->fresh()->open_invoice_count)->toBe(2);

    app(VoidPayment::class)->handle($payment, $this->s['finance'], 'Wrong');
    $voidInvoice();

    expect($this->s['inv1']->fresh()->status)->toBe(InvoiceDocumentStatus::Voided)->and($this->s['order']->fresh()->open_invoice_count)->toBe(1);
});

test('P10 a closed order cannot be revised, voided, delivered or invoiced', function () {
    verifiedPayment($this->s, $this->s['inv1'], $this->x);
    verifiedPayment($this->s, $this->s['inv2'], $this->x);
    $order = $this->s['order']->fresh();

    expect($order->status)->toBe(PurchaseOrderStatus::Closed)
        ->and(fn () => app(RevisePurchaseOrder::class)->handle($order, ['items' => []], 'x', $this->s['sales']))->toThrow(InvalidStatusTransition::class)
        ->and(fn () => app(VoidPurchaseOrder::class)->handle($order, $this->s['sales'], 'x'))->toThrow(InvalidStatusTransition::class)
        ->and(paymentErrorKeys(fn () => app(CreateDeliveryNoteDraft::class)->handle($order, ['document_date' => '2026-12-10', 'shipping_address' => 'x', 'items' => [['purchase_order_item_id' => $this->s['itemA']->id, 'quantity' => 1]]], $this->s['ppic'])))->toBe(['purchase_order'])
        ->and(paymentErrorKeys(fn () => app(CreateInvoiceDraft::class)->handle($order, ['delivery_note_ids' => [$this->s['sj1']->id]], $this->s['finance'])))->toBe(['purchase_order']);
});

test('P11 payments for a draft or a voided invoice are refused', function () {
    // Voiding INV2 frees SJ2, which a new draft can take.
    $voided = app(VoidInvoice::class)->handle($this->s['inv2'], $this->s['finance'], 'Wrong');
    $draft = app(CreateInvoiceDraft::class)->handle(
        $this->s['order'], ['document_date' => '2026-12-10', 'delivery_note_ids' => [$this->s['sj2']->id]], $this->s['finance'],
    );

    expect($draft->status)->toBe(InvoiceDocumentStatus::Draft)
        ->and(paymentErrorKeys(fn () => pendingPayment($this->s, Invoice::query()->find($draft->id), 1)))->toContain('invoice')
        ->and(paymentErrorKeys(fn () => pendingPayment($this->s, $voided, 1)))->toContain('invoice');
});

test('P12 Terbilang spells the amounts as the receipt needs them', function () {
    expect(Terbilang::rupiah(1_250_500))->toBe('satu juta dua ratus lima puluh ribu lima ratus rupiah')
        ->and(Terbilang::rupiah(1_000))->toBe('seribu rupiah');
});

/**
 * @return array<string, mixed>
 */
function paymentPayload(array $overrides = []): array
{
    return ['payment_date' => '2026-12-10', 'amount' => '444000', 'method' => 'transfer', 'reference' => 'TRX-1', ...$overrides];
}

test('P1 over HTTP: finance records, verifies and sees the receipt number with the amount in words', function () {
    app()->setLocale('id');
    $this->actingAs($this->s['finance']);
    $this->get(route('payments.create', $this->s['inv1']))->assertOk()->assertSee('max="1110000"', false);

    $this->post(route('payments.store', $this->s['inv1']), paymentPayload(['status' => 'verified', 'receipt_number' => 'FAKE', 'customer_id' => 999]))
        ->assertSessionHasNoErrors();
    $payment = Payment::query()->sole();
    expect($payment)->status->toBe(PaymentStatus::Pending)->receipt_number->toBeNull()->customer_id->toBe($this->s['inv1']->customer_id);

    $this->get(route('payments.edit', $payment))->assertOk()->assertSee('max="1110000"', false);
    $this->put(route('payments.update', $payment), paymentPayload(['amount' => '1110000']))->assertSessionHasNoErrors();
    $this->post(route('payments.verify', $payment))->assertSessionHas('success');

    $this->get(route('payments.show', $payment))->assertOk()->assertSee('KW-ACM/2026/12/001')->assertSee('satu juta seratus sepuluh ribu rupiah');
    $this->get(route('invoices.show', $this->s['inv1']))->assertSee('Lunas (Closed)')->assertSee('Sisa tagihan')->assertSee('Rp 1.110.000');
});

test('P2 over HTTP: the invoice page offers to record a payment until it is closed', function () {
    $this->actingAs($this->s['finance']);
    $button = route('payments.create', $this->s['inv1']);

    $this->get(route('invoices.show', $this->s['inv1']))->assertSee($button)->assertSee('Catat Pembayaran');

    verifiedPayment($this->s, $this->s['inv1'], $this->x);

    $this->get(route('invoices.show', $this->s['inv1']))->assertDontSee($button);
    $this->get(route('payments.create', $this->s['inv1']))->assertRedirect(route('invoices.show', $this->s['inv1']))->assertSessionHas('error');
    $this->post(route('payments.store', $this->s['inv1']), paymentPayload(['amount' => '1']))->assertSessionHasErrors('invoice');
});

test('P3 over HTTP: an amount above what is left comes back as a form error', function () {
    $this->actingAs($this->s['finance']);

    $this->from(route('payments.create', $this->s['inv1']))->post(route('payments.store', $this->s['inv1']), paymentPayload(['amount' => (string) ($this->x + 1)]))
        ->assertRedirect(route('payments.create', $this->s['inv1']))->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('payments', 0);
});

test('P5 over HTTP: rejecting needs a reason', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 100_000);
    $this->actingAs($this->s['finance']);

    $this->post(route('payments.reject', $payment), ['rejection_reason' => ''])->assertSessionHasErrors('rejection_reason');
    $this->post(route('payments.reject', $payment), ['rejection_reason' => 'Wrong account'])->assertSessionHas('success');

    expect($payment->fresh())->status->toBe(PaymentStatus::Rejected)->receipt_number->toBeNull();
});

test('P7 over HTTP: voiding the payment shows the order as issued again', function () {
    app()->setLocale('id');
    verifiedPayment($this->s, $this->s['inv1'], $this->x);
    $payment = verifiedPayment($this->s, $this->s['inv2'], $this->x);
    $this->actingAs($this->s['finance']);

    $this->get(route('purchase-orders.show', $this->s['order']))->assertSee('Ditutup');

    $this->post(route('payments.void', $payment), ['void_reason' => ''])->assertSessionHasErrors('void_reason');
    $this->post(route('payments.void', $payment), ['void_reason' => 'Bounced'])->assertSessionHas('success');

    expect($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);
    $this->get(route('payments.show', $payment))->assertSee('Bounced')->assertDontSee(route('payments.void', $payment));
});

test('A1 only finance changes payments while sales and management only read', function (DefaultRole $role, bool $canWrite) {
    $pending = pendingPayment($this->s, $this->s['inv1'], 100_000);
    $this->actingAs($this->s[$role->value]);

    $this->get(route('payments.index'))->assertOk();
    $this->get(route('payments.show', $pending))->assertOk();

    if (! $canWrite) {
        $this->get(route('payments.create', $this->s['inv1']))->assertForbidden();
        $this->get(route('payments.edit', $pending))->assertForbidden();
        $this->get(route('payments.show', $pending))->assertDontSee(route('payments.verify', $pending))->assertDontSee(route('payments.edit', $pending));
        $this->get(route('invoices.show', $this->s['inv1']))->assertDontSee(route('payments.create', $this->s['inv1']));

        foreach ([
            ['post', route('payments.store', $this->s['inv1'])],
            ['put', route('payments.update', $pending)],
            ['delete', route('payments.destroy', $pending)],
            ['post', route('payments.verify', $pending)],
            ['post', route('payments.reject', $pending)],
            ['post', route('payments.void', $pending)],
        ] as [$method, $url]) {
            expect($this->{$method}($url, paymentPayload(['rejection_reason' => 'x', 'void_reason' => 'x']))->status())->toBe(403, "{$method} {$url}");
        }

        expect($pending->fresh())->status->toBe(PaymentStatus::Pending);
        $this->assertDatabaseCount('payments', 1);

        return;
    }

    $this->get(route('payments.create', $this->s['inv1']))->assertOk();
    $this->put(route('payments.update', $pending), paymentPayload(['amount' => '200000']))->assertSessionHasNoErrors();
    expect($pending->fresh()->amount)->toBe(200_000);
    $second = pendingPayment($this->s, $this->s['inv1'], 100_000);
    $this->delete(route('payments.destroy', $second))->assertRedirect(route('payments.index'));
    $this->assertDatabaseMissing('payments', ['id' => $second->id]);
    $this->post(route('payments.verify', $pending))->assertSessionHas('success');
    $this->post(route('payments.void', $pending), ['void_reason' => 'Wrong'])->assertSessionHas('success');
})->with([
    'finance' => [DefaultRole::Finance, true],
    'sales' => [DefaultRole::Sales, false],
    'management' => [DefaultRole::Management, false],
]);

// The phase 1 contract gives ppic no payment permission at all.
test('A1 users without payment permissions get 403 on every route', function (?DefaultRole $role) {
    $pending = pendingPayment($this->s, $this->s['inv1'], 100_000);
    $this->actingAs($role === null ? User::factory()->create() : $this->s['ppic']);

    foreach ([
        ['get', route('payments.index')],
        ['get', route('payments.show', $pending)],
        ['get', route('payments.create', $this->s['inv1'])],
        ['get', route('payments.edit', $pending)],
        ['post', route('payments.store', $this->s['inv1'])],
        ['put', route('payments.update', $pending)],
        ['delete', route('payments.destroy', $pending)],
        ['post', route('payments.verify', $pending)],
        ['post', route('payments.reject', $pending)],
        ['post', route('payments.void', $pending)],
    ] as [$method, $url]) {
        expect($this->{$method}($url)->status())->toBe(403, "{$method} {$url}");
    }
})->with(['no role' => [null], 'ppic' => [DefaultRole::Ppic]]);

test('M1 malformed input is rejected with a validation error, never a crash', function (string $field, mixed $value) {
    $payload = paymentPayload();
    data_set($payload, $field, $value);
    $this->actingAs($this->s['finance']);

    $this->postJson(route('payments.store', $this->s['inv1']), $payload)->assertUnprocessable();
    $this->from(route('payments.create', $this->s['inv1']))->followingRedirects()->post(route('payments.store', $this->s['inv1']), $payload)->assertOk();

    $this->assertDatabaseCount('payments', 0);
})->with([
    ['payment_date', ['x']],
    ['payment_date', 'not a date'],
    ['amount', ['1']],
    ['amount', '1.5'],
    ['amount', '-100'],
    ['amount', '0'],
    ['amount', 'abc'],
    ['method', ['transfer']],
    ['method', 'crypto'],
    ['reference', ['x']],
    ['notes', ['x']],
]);

test('M1 reasons must be strings and edits keep the same limits', function () {
    $pending = pendingPayment($this->s, $this->s['inv1'], 100_000);
    $verified = verifiedPayment($this->s, $this->s['inv2'], 100_000);
    $this->actingAs($this->s['finance']);

    $this->postJson(route('payments.reject', $pending), ['rejection_reason' => ['x']])->assertUnprocessable();
    $this->postJson(route('payments.void', $verified), ['void_reason' => ['x']])->assertUnprocessable();
    $this->putJson(route('payments.update', $pending), paymentPayload(['amount' => '1.5']))->assertUnprocessable();
    $this->putJson(route('payments.update', $pending), paymentPayload(['method' => ['cash']]))->assertUnprocessable();

    expect($pending->fresh())->status->toBe(PaymentStatus::Pending)->amount->toBe(100_000)
        ->and($verified->fresh()->status)->toBe(PaymentStatus::Verified);
});

test('the payment list can be filtered and ignores malformed filters', function (Closure $query, int $expected) {
    verifiedPayment($this->s, $this->s['inv1'], 100_000, ['method' => 'cash']);
    pendingPayment($this->s, $this->s['inv2'], 50_000, ['payment_date' => '2026-11-01', 'method' => 'giro']);

    $payments = $this->actingAs($this->s['finance'])->get(route('payments.index', $query()))->assertOk()->viewData('payments');

    expect($payments)->toHaveCount($expected);
})->with([
    'all' => [fn () => [], 2],
    'pending quick filter' => [fn () => ['status' => 'pending'], 1],
    'method' => [fn () => ['method' => 'cash'], 1],
    'receipt number' => [fn () => ['receipt_number' => 'KW-ACM/2026/12/001'], 1],
    'invoice' => [fn () => ['invoice_id' => test()->s['inv2']->id], 1],
    'date range' => [fn () => ['date_to' => '2026-11-30'], 1],
    'arrays' => [fn () => ['status' => ['x'], 'method' => ['x'], 'invoice_id' => ['1'], 'receipt_number' => ['x'], 'date_from' => ['x'], 'customer_id' => ['1']], 2],
]);

test('the sidebar links to payments for readers', function () {
    $link = 'href="'.route('payments.index').'"';

    $this->actingAs($this->s['management'])->get(route('dashboard'))->assertSee($link, false);
    $this->actingAs($this->s['ppic'])->get(route('dashboard'))->assertDontSee($link, false);
});

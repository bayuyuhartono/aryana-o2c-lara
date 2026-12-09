<?php

use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Actions\DeletePendingPayment;
use App\Domains\Payment\Actions\RecordPayment;
use App\Domains\Payment\Actions\RejectPayment;
use App\Domains\Payment\Actions\UpdatePendingPayment;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Events\PendingPaymentCountChanged;
use App\Domains\Payment\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/PaymentFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->s = paymentScenario();
    $this->pendingCount = fn (): int => $this->s['inv1']->fresh()->pending_payment_count;
});

test('an invoice with a pending payment cannot be voided, so no pending payment is left orphaned', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 500_000);
    $voidInvoice = fn () => app(VoidInvoice::class)->handle($this->s['inv1']->fresh(), $this->s['finance'], 'Wrong');

    expect(paymentErrorKeys($voidInvoice))->toBe(['void_reason'])
        ->and($this->s['inv1']->fresh()->status)->toBe(InvoiceDocumentStatus::Issued)
        ->and($this->s['inv1']->fresh()->isVoidable())->toBeFalse()
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);

    try {
        $voidInvoice();
    } catch (ValidationException $exception) {
        expect($exception->errors()['void_reason'][0])->toBe(__('Finish (verify, reject or delete) the payments waiting for verification first.'));
    }
});

test('once the pending payment is rejected or deleted the invoice can be voided', function (string $how) {
    $payment = pendingPayment($this->s, $this->s['inv1'], 500_000);

    if ($how === 'rejected') {
        app(RejectPayment::class)->handle($payment, $this->s['finance'], 'Wrong account');
    } else {
        app(DeletePendingPayment::class)->handle($payment);
    }

    expect($this->s['inv1']->fresh()->isVoidable())->toBeTrue()
        ->and(app(VoidInvoice::class)->handle($this->s['inv1']->fresh(), $this->s['finance'], 'Wrong')->status)->toBe(InvoiceDocumentStatus::Voided);
})->with(['rejected', 'deleted']);

test('the pending count is right after every action', function () {
    expect(($this->pendingCount)())->toBe(0);

    $first = pendingPayment($this->s, $this->s['inv1'], 100_000);
    expect(($this->pendingCount)())->toBe(1);

    $second = pendingPayment($this->s, $this->s['inv1'], 200_000);
    expect(($this->pendingCount)())->toBe(2);

    app(UpdatePendingPayment::class)->handle($second, ['payment_date' => '2026-12-10', 'amount' => 250_000, 'method' => 'cash']);
    expect(($this->pendingCount)())->toBe(2);

    app(VerifyPayment::class)->handle($first, $this->s['finance']);
    expect(($this->pendingCount)())->toBe(1);

    app(RejectPayment::class)->handle($second, $this->s['finance'], 'No');
    expect(($this->pendingCount)())->toBe(0);

    $third = pendingPayment($this->s, $this->s['inv1'], 1_000);
    expect(($this->pendingCount)())->toBe(1);

    app(DeletePendingPayment::class)->handle($third);
    expect(($this->pendingCount)())->toBe(0)
        ->and($this->s['inv2']->fresh()->pending_payment_count)->toBe(0);
});

test('a failing listener rolls the recording back', function () {
    Event::listen(PendingPaymentCountChanged::class, fn () => throw new RuntimeException('boom'));

    expect(fn () => pendingPayment($this->s, $this->s['inv1'], 100_000))->toThrow(RuntimeException::class);

    $this->assertDatabaseCount('payments', 0);
    expect(($this->pendingCount)())->toBe(0);
});

test('the listener is idempotent', function () {
    pendingPayment($this->s, $this->s['inv1'], 100_000);

    event(new PendingPaymentCountChanged($this->s['inv1']->id, 1));
    event(new PendingPaymentCountChanged($this->s['inv1']->id, 1));

    expect(($this->pendingCount)())->toBe(1);
});

/**
 * A pending payment whose invoice was voided, as it could exist in data from before the guard.
 */
function orphanPayment(): Payment
{
    $invoice = Invoice::factory()->voided()->create();

    return Payment::factory()->create(['invoice_id' => $invoice->id]);
}

test('verifying or editing a payment of a voided invoice is refused', function () {
    $orphan = orphanPayment();

    expect(paymentErrorKeys(fn () => app(VerifyPayment::class)->handle($orphan, $this->s['finance'])))->toBe(['invoice'])
        ->and(paymentErrorKeys(fn () => app(UpdatePendingPayment::class)->handle($orphan, ['payment_date' => '2026-12-10', 'amount' => 1, 'method' => 'cash'])))->toBe(['invoice'])
        ->and($orphan->fresh())->status->toBe(PaymentStatus::Pending)->receipt_number->toBeNull();
    $this->assertDatabaseMissing('document_counters', ['document_type' => 'KW']);
});

test('rejecting and deleting a payment of a voided invoice stay possible to clean up old data', function () {
    $rejectable = orphanPayment();
    $deletable = orphanPayment();

    expect(app(RejectPayment::class)->handle($rejectable, $this->s['finance'], 'Orphaned')->status)->toBe(PaymentStatus::Rejected);
    app(DeletePendingPayment::class)->handle($deletable);

    $this->assertDatabaseMissing('payments', ['id' => $deletable->id]);
});

test('the pages hide edit and verify for such a payment, keep reject and delete, and refuse the edit page', function () {
    app()->setLocale('id');
    $orphan = orphanPayment();
    $this->actingAs($this->s['finance']);

    $this->get(route('payments.show', $orphan))->assertOk()
        ->assertDontSee(route('payments.edit', $orphan))->assertDontSee(route('payments.verify', $orphan))
        ->assertSee(route('payments.reject', $orphan))->assertSee(route('payments.destroy', $orphan));
    $this->get(route('payments.edit', $orphan))->assertRedirect(route('payments.show', $orphan))->assertSessionHas('error');
    $this->post(route('payments.verify', $orphan))->assertSessionHasErrors('invoice');
    $this->put(route('payments.update', $orphan), ['payment_date' => '2026-12-10', 'amount' => '1', 'method' => 'cash'])->assertSessionHasErrors('invoice');

    $this->post(route('payments.reject', $orphan), ['rejection_reason' => 'Orphaned'])->assertSessionHas('success');
});

test('a normal pending payment still shows edit and verify', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 100_000);

    $this->actingAs($this->s['finance'])->get(route('payments.show', $payment))
        ->assertSee(route('payments.edit', $payment))->assertSee(route('payments.verify', $payment));
});

test('the void button is hidden while a payment waits for verification', function () {
    app()->setLocale('id');
    $this->actingAs($this->s['finance']);

    $this->get(route('invoices.show', $this->s['inv1']))->assertSee(route('invoices.void', $this->s['inv1']));

    $payment = pendingPayment($this->s, $this->s['inv1'], 100_000);
    $this->get(route('invoices.show', $this->s['inv1']))->assertDontSee(route('invoices.void', $this->s['inv1']));
    $this->post(route('invoices.void', $this->s['inv1']), ['void_reason' => 'Wrong'])->assertSessionHasErrors('void_reason');

    app(RejectPayment::class)->handle($payment, $this->s['finance'], 'No');
    $this->get(route('invoices.show', $this->s['inv1']))->assertSee(route('invoices.void', $this->s['inv1']));
});

test('no payment can be recorded on an invoice that was voided meanwhile', function () {
    app(VoidInvoice::class)->handle($this->s['inv1'], $this->s['finance'], 'Wrong');

    expect(paymentErrorKeys(fn () => app(RecordPayment::class)->handle($this->s['inv1']->fresh(), ['payment_date' => '2026-12-10', 'amount' => 1, 'method' => 'cash'], $this->s['finance'])))->toContain('invoice');
});

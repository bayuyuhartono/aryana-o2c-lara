<?php

use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Actions\DeletePendingPayment;
use App\Domains\Payment\Actions\RejectPayment;
use App\Domains\Payment\Actions\UpdatePendingPayment;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Actions\VoidPayment;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Events\InvoicePaidAmountChanged;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\VoidPurchaseOrder;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/PaymentFixtures.php';
require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->s = paymentScenario();
});

test('status transitions follow the contract', function (PaymentStatus $from, array $allowed) {
    foreach (PaymentStatus::cases() as $next) {
        expect($from->canTransitionTo($next))->toBe(in_array($next, $allowed, true), "{$from->value} to {$next->value}");
    }
})->with([
    [PaymentStatus::Pending, [PaymentStatus::Verified, PaymentStatus::Rejected]],
    [PaymentStatus::Verified, [PaymentStatus::Voided]],
    [PaymentStatus::Rejected, []],
    [PaymentStatus::Voided, []],
]);

test('actions refuse illegal transitions', function (string $state, Closure $action) {
    $payment = Payment::factory()->{$state}()->create();

    expect(fn () => $action($payment, $this->s['finance']))->toThrow(InvalidStatusTransition::class);
})->with(['verified', 'rejected', 'voided'])->with([
    'update' => [fn ($payment) => app(UpdatePendingPayment::class)->handle($payment, ['payment_date' => '2026-12-10', 'amount' => 1, 'method' => 'cash'])],
    'delete' => [fn ($payment) => app(DeletePendingPayment::class)->handle($payment)],
    'verify' => [fn ($payment, $user) => app(VerifyPayment::class)->handle($payment, $user)],
    'reject' => [fn ($payment, $user) => app(RejectPayment::class)->handle($payment, $user, 'x')],
]);

test('only verified payments can be voided', function (string $state) {
    $payment = Payment::factory()->when($state !== 'pending', fn ($factory) => $factory->{$state}())->create();

    expect(fn () => app(VoidPayment::class)->handle($payment, $this->s['finance'], 'x'))->toThrow(InvalidStatusTransition::class);
})->with(['pending', 'rejected', 'voided']);

test('recording stores a pending payment with the customer of the invoice and no receipt number', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 444_000, ['reference' => 'TRX-1', 'method' => 'giro']);

    expect($payment->fresh())->status->toBe(PaymentStatus::Pending)->receipt_number->toBeNull()->amount->toBe(444_000)
        ->customer_id->toBe($this->s['inv1']->customer_id)->reference->toBe('TRX-1')->created_by->toBe($this->s['finance']->id)
        ->and($this->s['inv1']->fresh()->paid_amount)->toBe(0);
});

test('instalments close the invoice and a further payment is refused', function () {
    $first = verifiedPayment($this->s, $this->s['inv1'], 444_000);

    expect($this->s['inv1']->fresh())->status->toBe(InvoiceDocumentStatus::PartiallyPaid)->paid_amount->toBe(444_000)
        ->and($first->fresh()->receipt_number)->toBe('KW-ACM/2026/12/001');

    $second = verifiedPayment($this->s, $this->s['inv1'], 666_000);

    expect($this->s['inv1']->fresh())->status->toBe(InvoiceDocumentStatus::Closed)->paid_amount->toBe(1_110_000)
        ->and($second->receipt_number)->toBe('KW-ACM/2026/12/002')
        ->and(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 1)))->toContain('invoice');
});

test('overpayment is refused when recording, also across pending records', function () {
    expect(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 1_110_001)))->toBe(['amount']);

    pendingPayment($this->s, $this->s['inv1'], 700_000);

    expect(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 410_001)))->toBe(['amount'])
        ->and(pendingPayment($this->s, $this->s['inv1'], 410_000)->amount)->toBe(410_000);
});

test('the amount and method are validated', function (array $overrides) {
    expect(paymentErrorKeys(fn () => pendingPayment($this->s, $this->s['inv1'], 1, $overrides)))->not->toBeEmpty();
})->with([
    'zero' => [['amount' => 0]],
    'negative' => [['amount' => -5]],
    'unknown method' => [['method' => 'crypto']],
]);

test('editing a pending payment keeps its own amount out of the limit', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 1_000_000);

    app(UpdatePendingPayment::class)->handle($payment, ['payment_date' => '2026-12-11', 'amount' => 1_110_000, 'method' => 'cash', 'reference' => 'R']);

    expect($payment->fresh())->amount->toBe(1_110_000)->method->value->toBe('cash')
        ->and(paymentErrorKeys(fn () => app(UpdatePendingPayment::class)->handle($payment, ['payment_date' => '2026-12-11', 'amount' => 1_110_001, 'method' => 'cash'])))->toBe(['amount']);
});

test('a pending payment can be deleted', function () {
    app(DeletePendingPayment::class)->handle(pendingPayment($this->s, $this->s['inv1'], 100));

    $this->assertDatabaseCount('payments', 0);
});

test('payments can only be recorded for an issued or partially paid invoice', function (string $state) {
    $invoice = Invoice::factory()->when($state !== 'draft', fn ($factory) => $factory->{$state}())->create();

    expect(paymentErrorKeys(fn () => pendingPayment($this->s, $invoice, 1)))->toContain('invoice');
})->with(['draft', 'voided', 'closed']);

test('verification checks the unpaid amount inside the lock and uses no receipt number when it fails', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 1_000_000);
    $payment->forceFill(['amount' => 1_200_000])->save();

    expect(paymentErrorKeys(fn () => app(VerifyPayment::class)->handle($payment, $this->s['finance'])))->toBe(['amount'])
        ->and($payment->fresh())->status->toBe(PaymentStatus::Pending)->receipt_number->toBeNull()
        ->and($this->s['inv1']->fresh()->paid_amount)->toBe(0);
    $this->assertDatabaseMissing('document_counters', ['document_type' => 'KW']);
});

test('a pending payment that no longer fits after other verifications is refused', function () {
    $big = pendingPayment($this->s, $this->s['inv1'], 700_000);
    $small = pendingPayment($this->s, $this->s['inv1'], 410_000);
    $small->forceFill(['amount' => 600_000])->save();

    app(VerifyPayment::class)->handle($big, $this->s['finance']);

    expect(paymentErrorKeys(fn () => app(VerifyPayment::class)->handle($small, $this->s['finance'])))->toBe(['amount']);
});

test('the receipt number follows the payment date', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 100_000, ['payment_date' => '2026-11-30']);

    expect($payment->receipt_number)->toBe('KW-ACM/2026/11/001')
        ->and(verifiedPayment($this->s, $this->s['inv1'], 100_000)->receipt_number)->toBe('KW-ACM/2026/12/001');
});

test('a rejected payment has no receipt number and does not reduce what can be recorded', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 500_000);

    $rejected = app(RejectPayment::class)->handle($payment, $this->s['finance'], 'Wrong account');

    expect($rejected)->status->toBe(PaymentStatus::Rejected)->receipt_number->toBeNull()->rejection_reason->toBe('Wrong account')->rejected_by->toBe($this->s['finance']->id)
        ->and(paymentErrorKeys(fn () => app(RejectPayment::class)->handle(pendingPayment($this->s, $this->s['inv1'], 1), $this->s['finance'], ' ')))->toBe(['rejection_reason'])
        ->and(pendingPayment($this->s, $this->s['inv1'], 1_109_999)->amount)->toBe(1_109_999)
        ->and($this->s['inv1']->fresh()->paid_amount)->toBe(0);
});

test('voiding a verified payment reopens the invoice and the order and never reuses the receipt number', function () {
    verifiedPayment($this->s, $this->s['inv1'], 1_110_000);
    $closing = verifiedPayment($this->s, $this->s['inv2'], 1_110_000);

    expect($this->s['inv2']->fresh()->status)->toBe(InvoiceDocumentStatus::Closed)
        ->and($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Closed);

    $voided = app(VoidPayment::class)->handle($closing, $this->s['finance'], 'Bounced');

    expect($voided)->status->toBe(PaymentStatus::Voided)->void_reason->toBe('Bounced')->receipt_number->toBe('KW-ACM/2026/12/002')
        ->and($this->s['inv2']->fresh())->status->toBe(InvoiceDocumentStatus::Issued)->paid_amount->toBe(0)
        ->and($this->s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued)
        ->and(verifiedPayment($this->s, $this->s['inv2'], 1_110_000)->receipt_number)->toBe('KW-ACM/2026/12/003');
});

test('voiding part of the payments moves a closed invoice back to partially paid', function () {
    verifiedPayment($this->s, $this->s['inv1'], 400_000);
    $rest = verifiedPayment($this->s, $this->s['inv1'], 710_000);
    expect($this->s['inv1']->fresh()->status)->toBe(InvoiceDocumentStatus::Closed);

    app(VoidPayment::class)->handle($rest, $this->s['finance'], 'Wrong');

    expect($this->s['inv1']->fresh())->status->toBe(InvoiceDocumentStatus::PartiallyPaid)->paid_amount->toBe(400_000);
});

test('voiding needs a reason', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 100_000);

    expect(paymentErrorKeys(fn () => app(VoidPayment::class)->handle($payment, $this->s['finance'], ' ')))->toBe(['void_reason']);
});

test('closing needs delivery, invoicing and payment all complete', function () {
    // Everything delivered and invoiced, but INV2 still unpaid.
    verifiedPayment($this->s, $this->s['inv1'], 1_110_000);
    expect($this->s['order']->fresh())->status->toBe(PurchaseOrderStatus::Issued)->open_invoice_count->toBe(1);

    verifiedPayment($this->s, $this->s['inv2'], 1_110_000);
    expect($this->s['order']->fresh())->status->toBe(PurchaseOrderStatus::Closed)->open_invoice_count->toBe(0);
});

test('a paid-up order with quantity left to deliver stays issued', function () {
    $s = paymentScenario(orderQuantity: 3);

    verifiedPayment($s, $s['inv1'], 1_110_000);
    verifiedPayment($s, $s['inv2'], 1_110_000);

    expect($s['order']->fresh())->status->toBe(PurchaseOrderStatus::Issued)->open_invoice_count->toBe(0);
});

test('a delivery note that is not invoiced yet keeps the order issued although every invoice is paid', function () {
    $s = paymentScenario(invoiceSecond: false);

    verifiedPayment($s, $s['inv1'], 1_110_000);

    expect($s['order']->fresh())->status->toBe(PurchaseOrderStatus::Issued)->open_invoice_count->toBe(0)
        ->and($s['itemA']->fresh()->invoiced_quantity)->toBe(1);
});

test('issuing and voiding an invoice keep the open invoice count of the order', function () {
    expect($this->s['order']->fresh()->open_invoice_count)->toBe(2);

    app(VoidInvoice::class)->handle($this->s['inv2'], $this->s['finance'], 'Wrong');
    expect($this->s['order']->fresh()->open_invoice_count)->toBe(1);

    verifiedPayment($this->s, $this->s['inv1'], 400_000);
    expect($this->s['order']->fresh()->open_invoice_count)->toBe(1);

    verifiedPayment($this->s, $this->s['inv1'], 710_000);
    expect($this->s['order']->fresh()->open_invoice_count)->toBe(0);
});

test('an invoice with a verified payment cannot be voided until the payment is voided', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 400_000);

    // PartiallyPaid and Closed invoices cannot be voided at all; the paid amount guard covers a stale Issued one.
    expect(fn () => app(VoidInvoice::class)->handle($this->s['inv1'], $this->s['finance'], 'x'))->toThrow(InvalidStatusTransition::class)
        ->and($this->s['inv1']->fresh()->status)->toBe(InvoiceDocumentStatus::PartiallyPaid);

    app(VoidPayment::class)->handle($payment, $this->s['finance'], 'Wrong');

    expect(app(VoidInvoice::class)->handle($this->s['inv1']->fresh(), $this->s['finance'], 'Now fine')->status)->toBe(InvoiceDocumentStatus::Voided)
        ->and($this->s['order']->fresh()->open_invoice_count)->toBe(1);
});

test('a closed order cannot be revised, voided, delivered or invoiced', function () {
    verifiedPayment($this->s, $this->s['inv1'], 1_110_000);
    verifiedPayment($this->s, $this->s['inv2'], 1_110_000);
    $order = $this->s['order']->fresh();
    expect($order->status)->toBe(PurchaseOrderStatus::Closed);

    expect(fn () => app(RevisePurchaseOrder::class)->handle($order, ['items' => []], 'x', $this->s['sales']))->toThrow(InvalidStatusTransition::class)
        ->and(fn () => app(VoidPurchaseOrder::class)->handle($order, $this->s['sales'], 'x'))->toThrow(InvalidStatusTransition::class)
        ->and(paymentErrorKeys(fn () => app(CreateDeliveryNoteDraft::class)->handle($order, ['document_date' => '2026-12-10', 'shipping_address' => 'x', 'items' => [['purchase_order_item_id' => $this->s['itemA']->id, 'quantity' => 1]]], $this->s['ppic'])))->toBe(['purchase_order'])
        ->and(paymentErrorKeys(fn () => app(CreateInvoiceDraft::class)->handle($order, ['delivery_note_ids' => [$this->s['sj1']->id]], $this->s['finance'])))->toBe(['purchase_order']);
});

test('closing and reopening the order are written to the audit log', function () {
    verifiedPayment($this->s, $this->s['inv1'], 1_110_000);
    $closing = verifiedPayment($this->s, $this->s['inv2'], 1_110_000);
    app(VoidPayment::class)->handle($closing, $this->s['finance'], 'Bounced');

    expect(Activity::query()->forSubject($this->s['order'])->whereIn('event', ['closed', 'reopened'])->oldest('id')->pluck('event')->all())->toBe(['closed', 'reopened']);
});

test('a revision that leaves the order fully delivered, invoiced and paid closes it', function () {
    $s = paymentScenario(orderQuantity: 3);
    verifiedPayment($s, $s['inv1'], 1_110_000);
    verifiedPayment($s, $s['inv2'], 1_110_000);
    expect($s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Issued);

    app(RevisePurchaseOrder::class)->handle($s['order']->fresh(), [
        'payment_term_days' => 14, 'apply_vat' => true,
        'items' => [['id' => $s['itemA']->id, 'product_id' => $s['itemA']->product_id, 'quantity' => 2, 'unit_price' => 1_000_000]],
    ], 'Only two needed', $s['sales']);

    expect($s['order']->fresh()->status)->toBe(PurchaseOrderStatus::Closed);
});

test('verification, rejection and voiding are written to the audit log', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 400_000);
    app(VoidPayment::class)->handle($payment, $this->s['finance'], 'Wrong');
    app(RejectPayment::class)->handle(pendingPayment($this->s, $this->s['inv1'], 1), $this->s['finance'], 'No');

    $events = Activity::query()->forSubject($payment)->whereIn('event', ['verified', 'voided'])->oldest('id')->get();

    expect($events->pluck('event')->all())->toBe(['verified', 'voided'])
        ->and($events[0]->causer->is($this->s['finance']))->toBeTrue()
        ->and($events[0]->attribute_changes['attributes']['receipt_number'])->toBe('KW-ACM/2026/12/001')
        ->and(Activity::query()->forSubject($this->s['inv1'])->forEvent('partially_paid')->count())->toBe(1);
});

test('a failing listener rolls the whole verification back and uses no receipt number', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 400_000);
    Event::listen(InvoicePaidAmountChanged::class, fn () => throw new RuntimeException('boom'));

    expect(fn () => app(VerifyPayment::class)->handle($payment, $this->s['finance']))->toThrow(RuntimeException::class);

    expect($payment->fresh())->status->toBe(PaymentStatus::Pending)->receipt_number->toBeNull()
        ->and($this->s['inv1']->fresh())->paid_amount->toBe(0)->status->toBe(InvoiceDocumentStatus::Issued);
    $this->assertDatabaseMissing('document_counters', ['document_type' => 'KW']);
});

test('the invoice listener is idempotent', function () {
    verifiedPayment($this->s, $this->s['inv1'], 400_000);

    event(new InvoicePaidAmountChanged($this->s['inv1']->id, 400_000));
    event(new InvoicePaidAmountChanged($this->s['inv1']->id, 400_000));

    expect($this->s['inv1']->fresh())->paid_amount->toBe(400_000)->status->toBe(InvoiceDocumentStatus::PartiallyPaid)
        ->and(Activity::query()->forSubject($this->s['inv1'])->forEvent('partially_paid')->count())->toBe(1);
});

test('H1 verifying a payment is audited with old and new status, the receipt number, the user and the time', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 400_000);

    expectAuditTrail(auditEntry($payment, 'verified'), $this->s['finance'], ['status' => 'pending'], ['status' => 'verified', 'receipt_number' => 'KW-ACM/2026/12/001']);
});

test('H1 rejecting a payment is audited with the reason, old and new status, the user and the time', function () {
    $payment = pendingPayment($this->s, $this->s['inv1'], 100_000);

    app(RejectPayment::class)->handle($payment, $this->s['finance'], 'Not received');

    expectAuditTrail(auditEntry($payment, 'rejected'), $this->s['finance'], ['status' => 'pending'], ['status' => 'rejected']);
    expect(json_encode(auditEntry($payment, 'rejected')->attribute_changes['attributes']))->toContain('Not received');
});

test('H2 voiding a payment is audited with the reason, old and new status, the user and the time', function () {
    $payment = verifiedPayment($this->s, $this->s['inv1'], 400_000);

    app(VoidPayment::class)->handle($payment, $this->s['finance'], 'Wrong');

    expectAuditTrail(auditEntry($payment, 'voided'), $this->s['finance'], ['status' => 'verified'], ['status' => 'voided', 'void_reason' => 'Wrong']);
});

test('H1 a payment status change moves the invoice and the order with their own audit entries (old and new values, user)', function () {
    $this->actingAs($this->s['finance']);
    $payment = verifiedPayment($this->s, $this->s['inv1'], 1_110_000);

    expectAuditTrail(auditEntry($this->s['inv1'], 'closed'), $this->s['finance'], ['status' => 'issued'], ['status' => 'closed']);

    verifiedPayment($this->s, $this->s['inv2'], 1_110_000);
    expectAuditTrail(auditEntry($this->s['order'], 'closed'), $this->s['finance'], ['status' => 'issued'], ['status' => 'closed']);

    app(VoidPayment::class)->handle($payment, $this->s['finance'], 'Bounced');

    expectAuditTrail(auditEntry($this->s['inv1'], 'issued'), $this->s['finance'], ['status' => 'closed'], ['status' => 'issued']);
    expectAuditTrail(auditEntry($this->s['order'], 'reopened'), $this->s['finance'], ['status' => 'closed'], ['status' => 'issued']);
});

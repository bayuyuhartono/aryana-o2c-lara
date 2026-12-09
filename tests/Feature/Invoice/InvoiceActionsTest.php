<?php

use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Invoice\Actions\DeleteInvoiceDraft;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Actions\UpdateInvoiceDraft;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Events\DeliveryNotesInvoiceStatusChanged;
use App\Domains\Invoice\Events\InvoicedQuantitiesChanged;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/InvoiceFixtures.php';
require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->s = invoiceScenario();
});

test('status transitions follow the contract', function (InvoiceDocumentStatus $from, array $allowed) {
    foreach (InvoiceDocumentStatus::cases() as $next) {
        expect($from->canTransitionTo($next))->toBe(in_array($next, $allowed, true), "{$from->value} to {$next->value}");
    }
})->with([
    [InvoiceDocumentStatus::Draft, [InvoiceDocumentStatus::Issued]],
    [InvoiceDocumentStatus::Issued, [InvoiceDocumentStatus::PartiallyPaid, InvoiceDocumentStatus::Closed, InvoiceDocumentStatus::Voided]],
    [InvoiceDocumentStatus::PartiallyPaid, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::Closed]],
    [InvoiceDocumentStatus::Closed, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid, InvoiceDocumentStatus::Voided]],
    [InvoiceDocumentStatus::Voided, []],
]);

test('the closed label is "Paid (Closed)" and only issued, partially paid and closed are active', function () {
    app()->setLocale('en');

    expect(InvoiceDocumentStatus::Closed->label())->toBe('Paid (Closed)')
        ->and(InvoiceDocumentStatus::active())->toBe([InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid, InvoiceDocumentStatus::Closed]);
});

test('actions refuse illegal transitions', function (string $state, Closure $action) {
    $invoice = Invoice::factory()->{$state}()->create();

    expect(fn () => $action($invoice, $this->s['finance']))->toThrow(InvalidStatusTransition::class);
})->with(['issued', 'closed', 'voided'])->with([
    'update' => [fn ($invoice) => app(UpdateInvoiceDraft::class)->handle($invoice, ['delivery_note_ids' => []])],
    'delete' => [fn ($invoice) => app(DeleteInvoiceDraft::class)->handle($invoice)],
    'issue' => [fn ($invoice, $user) => app(IssueInvoice::class)->handle($invoice, $user)],
]);

test('a draft invoice cannot be voided, and a voided one cannot be voided again', function (string $state) {
    $invoice = Invoice::factory()->when($state !== 'draft', fn ($factory) => $factory->{$state}())->create();

    expect(fn () => app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'x'))->toThrow(InvalidStatusTransition::class);
})->with(['draft', 'voided']);

test('a draft has no number, builds its lines from the delivery notes and reserves nothing', function () {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);

    expect($draft->fresh())->number->toBeNull()->status->toBe(InvoiceDocumentStatus::Draft)->due_date->toBeNull()
        ->customer_id->toBe($this->s['order']->customer_id)->billing_address->toBe($this->s['customer']->billing_address)
        ->payment_term_days->toBe(14)->subtotal->toBe(4_000_000)
        ->and($draft->items()->sole())->quantity->toBe(4)->unit_price->toBe(1_000_000)->line_total->toBe(4_000_000)
        ->and($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)
        ->and($this->s['itemA']->fresh()->invoiced_quantity)->toBe(0);
});

test('editing a draft rebuilds the lines from the chosen delivery notes', function () {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);

    app(UpdateInvoiceDraft::class)->handle($draft, ['delivery_note_ids' => [$this->s['sj2']->id, $this->s['sj3']->id], 'billing_address' => 'Jl. Tagih 2', 'document_date' => '2026-12-11']);

    expect($draft->fresh())->billing_address->toBe('Jl. Tagih 2')->subtotal->toBe(6_999_999)
        ->and($draft->items()->count())->toBe(3)
        ->and($draft->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$this->s['sj2']->id, $this->s['sj3']->id]);
});

test('an invoice with something to pay is issued as Issued', function () {
    expect(issuedInvoice($this->s, [$this->s['sj1']])->status)->toBe(InvoiceDocumentStatus::Issued)
        ->and($this->s['order']->fresh()->open_invoice_count)->toBe(1);
});

test('issuing sets number, due date and snapshots, and later master changes do not touch them', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);
    $this->s['customer']->update(['company_name' => 'Renamed', 'billing_address' => 'Elsewhere']);

    expect($invoice->fresh())->number->toBe('INV-ACM/2026/12/001')->status->toBe(InvoiceDocumentStatus::Issued)
        ->issued_by->toBe($this->s['finance']->id)->payment_term_days->toBe(14)
        ->and($invoice->fresh()->due_date->toDateString())->toBe('2026-12-24')
        ->and($invoice->fresh()->customer_snapshot['company_name'])->not->toBe('Renamed')
        ->and($invoice->fresh()->billing_address)->not->toBe('Elsewhere');
});

test('issuing updates the delivery notes and the order lines, and voiding reverses both', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj2']]);

    expect($this->s['sj2']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Invoiced)
        ->and($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)
        ->and($this->s['itemA']->fresh()->invoiced_quantity)->toBe(6)
        ->and($this->s['itemB']->fresh()->invoiced_quantity)->toBe(1);

    app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'Wrong');

    expect($this->s['sj2']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)
        ->and($this->s['itemA']->fresh()->invoiced_quantity)->toBe(0)
        ->and($this->s['itemB']->fresh()->invoiced_quantity)->toBe(0);
});

test('voiding stores the reason and the number is never reused', function () {
    $invoice = app(VoidInvoice::class)->handle(issuedInvoice($this->s, [$this->s['sj1']]), $this->s['finance'], 'Wrong price');

    expect($invoice)->status->toBe(InvoiceDocumentStatus::Voided)->void_reason->toBe('Wrong price')->voided_by->toBe($this->s['finance']->id)
        ->and(issuedInvoice($this->s, [$this->s['sj1']])->number)->toBe('INV-ACM/2026/12/002');
});

test('voiding needs a reason and is refused when something was paid', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect(invoiceErrorKeys(fn () => app(VoidInvoice::class)->handle($invoice, $this->s['finance'], ' ')))->toBe(['void_reason']);

    $invoice->forceFill(['paid_amount' => 1])->save();
    expect(invoiceErrorKeys(fn () => app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'x')))->toBe(['void_reason'])
        ->and($invoice->fresh()->status)->toBe(InvoiceDocumentStatus::Issued)
        ->and($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Invoiced);
});

test('invoices can only be made and issued for an issued order', function (string $status) {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);
    $this->s['order']->forceFill(['status' => $status])->save();

    expect(invoiceErrorKeys(fn () => app(IssueInvoice::class)->handle($draft, $this->s['finance'])))->toBe(['purchase_order'])
        ->and(invoiceErrorKeys(fn () => invoiceDraft($this->s, [$this->s['sj1']])))->toBe(['purchase_order'])
        ->and($draft->fresh()->number)->toBeNull();
    $this->assertDatabaseCount('document_counters', 2);
})->with(['voided', 'closed']);

test('a delivery note whose invoice_status was not refreshed is still caught by the active invoice check', function () {
    issuedInvoice($this->s, [$this->s['sj1']]);
    $draft = invoiceDraft($this->s, [$this->s['sj2']]);
    $draft->deliveryNotes()->attach($this->s['sj1']);

    $this->s['sj1']->forceFill(['invoice_status' => 'uninvoiced'])->save();

    expect(invoiceErrorKeys(fn () => app(IssueInvoice::class)->handle($draft, $this->s['finance'])))->not->toBeEmpty();
});

test('issuing refreshes the lines and totals from the current order, not from the draft', function () {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);
    $stale = $draft->fresh()->grand_total;

    // Prices may change on the order until something is invoiced.
    $this->s['itemA']->forceFill(['unit_price' => 1_100_000, 'line_subtotal' => 11_000_000])->save();
    $this->s['order']->forceFill(['subtotal' => 11_999_999])->save();

    $invoice = app(IssueInvoice::class)->handle($draft, $this->s['finance']);

    expect($invoice->items()->sole()->unit_price)->toBe(1_100_000)->and($invoice->subtotal)->toBe(4_400_000)->and($invoice->grand_total)->not->toBe($stale);
});

test('totals use the order snapshot rates and the tax base of the invoice', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($invoice->fresh()->only(['subtotal', 'discount_amount', 'dpp', 'vat_rate', 'vat_amount', 'income_tax23_rate', 'income_tax23_amount', 'grand_total', 'amount_due']))
        ->toBe([
            'subtotal' => 4_000_000, 'discount_amount' => 36_364, 'dpp' => 3_963_636, 'vat_rate' => '11.00', 'vat_amount' => 436_000,
            'income_tax23_rate' => '2.00', 'income_tax23_amount' => 79_273, 'grand_total' => 4_399_636, 'amount_due' => 4_320_363,
        ]);
});

test('due date is the document date plus the payment term, and overdue ignores drafts, closed and voided invoices', function () {
    $issued = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($issued->due_date->toDateString())->toBe('2026-12-24')->and($issued->isOverdue())->toBeFalse();

    $this->travelTo('2026-12-24 23:00:00');
    expect($issued->fresh()->isOverdue())->toBeFalse();

    $this->travelTo('2026-12-25 00:30:00');
    expect($issued->fresh()->isOverdue())->toBeTrue()
        ->and(Invoice::factory()->closed()->dueOn('2026-12-01')->create()->isOverdue())->toBeFalse()
        ->and(Invoice::factory()->voided()->dueOn('2026-12-01')->create()->isOverdue())->toBeFalse()
        ->and(Invoice::factory()->create()->isOverdue())->toBeFalse();
});

test('a failing listener rolls the whole issue back and uses no number', function (string $event) {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);
    Event::listen($event, fn () => throw new RuntimeException('boom'));

    expect(fn () => app(IssueInvoice::class)->handle($draft, $this->s['finance']))->toThrow(RuntimeException::class);

    expect($draft->fresh())->status->toBe(InvoiceDocumentStatus::Draft)->number->toBeNull()
        ->and($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)
        ->and($this->s['itemA']->fresh()->invoiced_quantity)->toBe(0);
    $this->assertDatabaseCount('document_counters', 2);
})->with([InvoicedQuantitiesChanged::class, DeliveryNotesInvoiceStatusChanged::class]);

test('the listeners are idempotent', function () {
    issuedInvoice($this->s, [$this->s['sj1']]);

    event(new InvoicedQuantitiesChanged($this->s['order']->id, [$this->s['itemA']->id => 4, $this->s['itemB']->id => 0], 4_000_000, 36_364));
    event(new InvoicedQuantitiesChanged($this->s['order']->id, [$this->s['itemA']->id => 4, $this->s['itemB']->id => 0], 4_000_000, 36_364));
    event(new DeliveryNotesInvoiceStatusChanged([$this->s['sj1']->id => DeliveryInvoiceStatus::Invoiced]));

    expect($this->s['itemA']->fresh()->invoiced_quantity)->toBe(4)->and($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Invoiced);
});

test('issue and void are written to the audit log', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);
    app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'Wrong');

    $activities = Activity::query()->forSubject($invoice)->whereIn('event', ['issued', 'voided'])->oldest('id')->get();

    expect($activities->pluck('event')->all())->toBe(['issued', 'voided'])
        ->and($activities[0]->causer->is($this->s['finance']))->toBeTrue()
        ->and($activities[0]->attribute_changes['attributes']['number'])->toBe('INV-ACM/2026/12/001');
});

test('a deleted draft leaves no lines and no delivery note links', function () {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);

    app(DeleteInvoiceDraft::class)->handle($draft);

    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('invoice_items', 0);
    $this->assertDatabaseCount('invoice_delivery_notes', 0);
});

test('the final discount is decided at issue, in the order of issuing', function () {
    $second = invoiceDraft($this->s, [$this->s['sj2']]);
    $first = invoiceDraft($this->s, [$this->s['sj1']]);

    // Both drafts estimate against an order with nothing invoiced yet.
    expect($first->discount_amount)->toBe(36_364)->and($second->discount_amount)->toBe(57_576);

    $issuedSecond = app(IssueInvoice::class)->handle($second, $this->s['finance']);
    $issuedFirst = app(IssueInvoice::class)->handle($first, $this->s['finance']);

    // SJ2 came first and took its cumulative share; SJ1 closes the gap behind it.
    expect($issuedSecond->discount_amount)->toBe(57_576)->and($issuedFirst->discount_amount)->toBe(36_364)
        ->and($issuedFirst->discount_amount + $issuedSecond->discount_amount)->toBe(93_940);
});

test('the order tracks the invoiced subtotal and discount, and voiding sets both back', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($this->s['order']->fresh())->invoiced_subtotal->toBe(4_000_000)->invoiced_discount->toBe(36_364);

    issuedInvoice($this->s, [$this->s['sj2']]);
    expect($this->s['order']->fresh())->invoiced_subtotal->toBe(10_333_333)->invoiced_discount->toBe(93_940);

    app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'Wrong');
    expect($this->s['order']->fresh())->invoiced_subtotal->toBe(6_333_333)->invoiced_discount->toBe(57_576);
});

test('voiding the only invoice returns both invoiced columns to zero', function () {
    app(VoidInvoice::class)->handle(issuedInvoice($this->s, [$this->s['sj1']]), $this->s['finance'], 'Wrong');

    expect($this->s['order']->fresh())->invoiced_subtotal->toBe(0)->invoiced_discount->toBe(0);
});

test('a revision that makes the remaining discount exceed the remaining value is refused', function () {
    // Big fixed discount: lowering the price of the uninvoiced line B would leave less value than discount to give.
    $this->s = invoiceScenario(['discount_value' => '10000000']);
    issuedInvoice($this->s, [$this->s['sj1']]);
    $order = $this->s['order']->fresh();
    $revise = fn (int $priceOfB) => app(RevisePurchaseOrder::class)->handle($order->fresh(), [
        ...$order->only(['payment_term_days', 'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']),
        'items' => [
            ['id' => $this->s['itemA']->id, 'product_id' => $this->s['itemA']->product_id, 'quantity' => 10, 'unit_price' => 1_000_000],
            ['id' => $this->s['itemB']->id, 'product_id' => $this->s['itemB']->product_id, 'quantity' => 3, 'unit_price' => $priceOfB],
        ],
    ], 'New price', $this->s['sales']);

    expect($order->invoiced_subtotal)->toBe(4_000_000)->and($order->invoiced_discount)->toBe(3_636_364)
        ->and(invoiceErrorKeys(fn () => $revise(1)))->toBe(['discount_value']);

    try {
        $revise(1);
    } catch (ValidationException $exception) {
        expect($exception->errors()['discount_value'][0])->toBe(__('This revision makes the remaining discount inconsistent with the value left to invoice.'));
    }

    expect($order->fresh()->revision)->toBe(0)
        ->and($revise(300_000)->revision)->toBe(1);
});

test('a revision that leaves less discount than was already given is refused', function () {
    $order = $this->s['order'];
    issuedInvoice($this->s, [$this->s['sj1']]);

    // Simulates a percentage discount whose base shrank: the order discount drops under what was given.
    $order->forceFill(['invoiced_discount' => 200_000])->save();

    expect(invoiceErrorKeys(fn () => app(RevisePurchaseOrder::class)->handle($order->fresh(), [
        'items' => [
            ['id' => $this->s['itemA']->id, 'product_id' => $this->s['itemA']->product_id, 'quantity' => 10, 'unit_price' => 1_000_000],
            ['id' => $this->s['itemB']->id, 'product_id' => $this->s['itemB']->product_id, 'quantity' => 3, 'unit_price' => 333_333],
        ],
        'notes' => 'x',
        ...$order->only(['payment_term_days', 'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']),
    ], 'Change', $this->s['sales'])))->toBe(['discount_value']);
});

test('an ordinary revision of an invoiced order passes the discount range', function () {
    issuedInvoice($this->s, [$this->s['sj1']]);
    $order = $this->s['order']->fresh();

    $revised = app(RevisePurchaseOrder::class)->handle($order, [
        ...$order->only(['payment_term_days', 'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']),
        'notes' => 'Updated note',
        'items' => $order->items()->get()->map(fn ($item): array => $item->only(['id', 'product_id', 'quantity', 'unit_price']))->all(),
    ], 'Note only', $this->s['sales']);

    expect($revised->revision)->toBe(1);
});

test('H1 issuing an invoice is audited with old and new status, the number, the user and the time', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expectAuditTrail(auditEntry($invoice, 'issued'), $this->s['finance'], ['status' => 'draft'], ['status' => 'issued', 'number' => 'INV-ACM/2026/12/001']);
});

test('H2 voiding an invoice is audited with the reason, old and new status, the user and the time', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'Wrong');

    expectAuditTrail(auditEntry($invoice, 'voided'), $this->s['finance'], ['status' => 'issued'], ['status' => 'voided', 'void_reason' => 'Wrong']);
});

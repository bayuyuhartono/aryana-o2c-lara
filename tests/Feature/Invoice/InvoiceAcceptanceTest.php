<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Actions\VoidDeliveryNote;
use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Actions\CreatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\IssuePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/InvoiceFixtures.php';

uses(RefreshDatabase::class);

/*
 * Acceptance scenarios of docs/qa/fase-6.md. Every test name starts with its scenario id. Data set:
 * order with A 10 x 1,000,000 and B 3 x 333,333 (subtotal 10,999,999), discount 100,001, VAT 11% and
 * income tax 2%, SJ1 = A 4, SJ2 = A 6 + B 1, SJ3 = B 2. Hand calculated discounts: SJ1 36,364,
 * SJ2 57,576, SJ3 6,061 (total 100,001).
 */
beforeEach(function () {
    $this->s = invoiceScenario();
});

/**
 * @return array<string, mixed>
 */
function orderRevision(PurchaseOrder $order, array $lines = [], array $header = []): array
{
    $items = $order->items()->get()->map(fn ($item): array => [
        ...$item->only(['id', 'product_id', 'quantity', 'unit_price', 'notes']),
        ...($lines[$item->id] ?? []),
    ])->all();

    return [
        ...$order->only(['customer_po_number', 'payment_term_days', 'payment_terms_note', 'notes', 'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']),
        'items' => $items,
        ...$header,
    ];
}

test('V1 an invoice from SJ1 bills A 4 x 1,000,000 with the prorated discount, taxes on the tax base, a number and a due date', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($invoice->items()->sole())->quantity->toBe(4)->unit_price->toBe(1_000_000)->line_total->toBe(4_000_000)->product_id->toBe($this->s['itemA']->product_id)
        ->and($invoice->fresh())->number->toBe('INV-ACM/2026/12/001')->subtotal->toBe(4_000_000)
        ->discount_amount->toBe(36_364)->dpp->toBe(3_963_636)->vat_amount->toBe(436_000)->income_tax23_amount->toBe(79_273)
        ->grand_total->toBe(4_399_636)->amount_due->toBe(4_320_363)
        ->and($invoice->fresh()->due_date->toDateString())->toBe('2026-12-24');
});

test('V2 a combined invoice of SJ2 + SJ3 completes the billing and the discounts add up to exactly 100,001', function () {
    $first = issuedInvoice($this->s, [$this->s['sj1']]);
    $second = issuedInvoice($this->s, [$this->s['sj2'], $this->s['sj3']]);

    expect($second->items()->count())->toBe(3)->and($second->subtotal)->toBe(6_999_999)->and($second->discount_amount)->toBe(57_576 + 6_061)
        ->and($first->discount_amount + $second->discount_amount)->toBe(100_001)
        ->and($this->s['itemA']->fresh()->invoiced_quantity)->toBe(10)->and($this->s['itemB']->fresh()->invoiced_quantity)->toBe(3);

    foreach (['sj1', 'sj2', 'sj3'] as $key) {
        expect($this->s[$key]->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Invoiced, $key);
    }
});

test('V3 a delivery note of another purchase order is refused, also in a manipulated request', function () {
    $other = PurchaseOrder::factory()->issued()->create();
    $foreign = DeliveryNote::factory()->issued()->create(['purchase_order_id' => $other->id]);

    expect(invoiceErrorKeys(fn () => invoiceDraft($this->s, [$foreign])))->toBe(['delivery_note_ids.0'])
        ->and(invoiceErrorKeys(fn () => invoiceDraft($this->s, [$this->s['sj1'], $foreign])))->toBe(['delivery_note_ids.1'])
        ->and(invoiceErrorKeys(fn () => app(CreateInvoiceDraft::class)->handle($this->s['order'], ['delivery_note_ids' => [999999]], $this->s['finance'])))->toBe(['delivery_note_ids.0']);
    $this->assertDatabaseCount('invoices', 0);
});

test('V4 draft, voided and already invoiced delivery notes are refused', function () {
    // Everything was delivered already, so build the draft note directly.
    $draftNote = DeliveryNote::factory()->create(['purchase_order_id' => $this->s['order']->id]);
    $voidedNote = app(VoidDeliveryNote::class)->handle($this->s['sj3'], $this->s['ppic'], 'Wrong');
    issuedInvoice($this->s, [$this->s['sj1']]);

    foreach ([$draftNote, $voidedNote, $this->s['sj1']] as $note) {
        expect(invoiceErrorKeys(fn () => invoiceDraft($this->s, [$note])))->toBe(['delivery_note_ids.0']);
    }

    $this->assertDatabaseCount('invoices', 1);
});

test('V5 two drafts choosing SJ1: the first issues, the second is refused per delivery note and uses no number', function () {
    $first = invoiceDraft($this->s, [$this->s['sj1']]);
    $second = invoiceDraft($this->s, [$this->s['sj1']]);

    app(IssueInvoice::class)->handle($first, $this->s['finance']);
    $counter = fn (): int => (int) DB::table('document_counters')->where('document_type', 'INV')->value('last_number');

    expect($counter())->toBe(1)
        ->and(invoiceErrorKeys(fn () => app(IssueInvoice::class)->handle($second, $this->s['finance'])))->toBe(['delivery_note_ids.0'])
        ->and($second->fresh())->status->toBe(InvoiceDocumentStatus::Draft)->number->toBeNull()
        ->and($counter())->toBe(1);
});

test('V6 voiding the middle invoice and reissuing it keeps the active discounts at exactly 100,001', function () {
    $a = issuedInvoice($this->s, [$this->s['sj1']]);
    $b = issuedInvoice($this->s, [$this->s['sj2']]);
    $c = issuedInvoice($this->s, [$this->s['sj3']]);
    expect([$a->discount_amount, $b->discount_amount, $c->discount_amount])->toBe([36_364, 57_576, 6_061]);

    app(VoidInvoice::class)->handle($b, $this->s['finance'], 'Wrong');
    $d = issuedInvoice($this->s, [$this->s['sj2']]);

    $active = Invoice::query()->whereIn('status', InvoiceDocumentStatus::active())->get();
    expect($active->sum('discount_amount'))->toBe(100_001)
        ->and($active->every(fn (Invoice $invoice): bool => $invoice->discount_amount >= 0 && $invoice->discount_amount <= $invoice->subtotal))->toBeTrue()
        ->and($d->discount_amount)->toBe(57_576);
});

test('V7 voiding INV-a puts SJ1 back to uninvoiced and lowers the invoiced quantity of A by 4', function () {
    $a = issuedInvoice($this->s, [$this->s['sj1']]);
    expect($this->s['itemA']->fresh()->invoiced_quantity)->toBe(4);

    app(VoidInvoice::class)->handle($a, $this->s['finance'], 'Wrong');

    expect($this->s['sj1']->fresh()->invoice_status)->toBe(DeliveryInvoiceStatus::Uninvoiced)->and($this->s['itemA']->fresh()->invoiced_quantity)->toBe(0);
});

test('V8 an invoice with a paid amount cannot be voided', function () {
    $a = issuedInvoice($this->s, [$this->s['sj1']]);
    $a->forceFill(['paid_amount' => 100])->save();

    expect(invoiceErrorKeys(fn () => app(VoidInvoice::class)->handle($a, $this->s['finance'], 'x')))->toBe(['void_reason'])
        ->and($a->fresh()->status)->toBe(InvoiceDocumentStatus::Issued);
});

test('V9 a new VAT rate effective today does not change an order that was issued with 11%', function () {
    TaxRate::factory()->vat('12.00')->create(['effective_from' => '2026-12-10']);

    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    expect($invoice->vat_rate)->toBe('11.00')->and($invoice->vat_amount)->toBe(436_000);
});

test('V10 an order without VAT and income tax gives an invoice without them', function () {
    $order = app(IssuePurchaseOrder::class)->handle(app(CreatePurchaseOrderDraft::class)->handle([
        'customer_id' => $this->s['customer']->id, 'document_date' => '2026-12-10',
        'items' => [['product_id' => Product::factory()->create()->id, 'quantity' => 5, 'unit_price' => 200_000]],
    ], $this->s['sales']), $this->s['sales']);
    $note = app(IssueDeliveryNote::class)->handle(app(CreateDeliveryNoteDraft::class)->handle($order, [
        'document_date' => '2026-12-10', 'shipping_address' => 'x',
        'items' => [['purchase_order_item_id' => $order->items()->firstOrFail()->id, 'quantity' => 5]],
    ], $this->s['ppic']), $this->s['ppic']);

    $invoice = app(IssueInvoice::class)->handle(app(CreateInvoiceDraft::class)->handle($order, ['delivery_note_ids' => [$note->id]], $this->s['finance']), $this->s['finance']);

    expect($invoice->fresh())->vat_rate->toBeNull()->vat_amount->toBe(0)->income_tax23_rate->toBeNull()->income_tax23_amount->toBe(0)
        ->discount_amount->toBe(0)->grand_total->toBe(1_000_000)->amount_due->toBe(1_000_000)->due_date->not->toBeNull();
});

test('V11 once invoiced, price, discount and tax of the order and the delivery note are locked, and open again after the void', function () {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);
    $revise = fn (array $lines = [], array $header = []) => app(RevisePurchaseOrder::class)->handle(
        $this->s['order']->fresh(), orderRevision($this->s['order']->fresh(), $lines, $header), 'Change', $this->s['sales'],
    );

    expect(invoiceErrorKeys(fn () => $revise([$this->s['itemA']->id => ['unit_price' => 900_000]])))->toContain('items.0.unit_price')
        ->and(invoiceErrorKeys(fn () => $revise(header: ['discount_type' => 'nominal', 'discount_value' => '5'])))->toBe(['discount_value'])
        ->and(invoiceErrorKeys(fn () => $revise(header: ['apply_vat' => false])))->toBe(['discount_value'])
        ->and(invoiceErrorKeys(fn () => app(VoidDeliveryNote::class)->handle($this->s['sj1'], $this->s['ppic'], 'x')))->toBe(['void_reason'])
        ->and($this->s['sj1']->fresh()->status)->toBe(DeliveryNoteStatus::Issued);

    app(VoidInvoice::class)->handle($invoice, $this->s['finance'], 'Wrong');

    $revised = $revise([$this->s['itemA']->id => ['unit_price' => 900_000]]);
    expect($revised->revision)->toBe(1)
        ->and($revise(header: ['discount_type' => 'nominal', 'discount_value' => '5000'])->discount_amount)->toBe(5_000)
        ->and($revise(header: ['apply_vat' => false])->vat_rate)->toBeNull()
        ->and(app(VoidDeliveryNote::class)->handle($this->s['sj1'], $this->s['ppic'], 'Wrong goods')->status)->toBe(DeliveryNoteStatus::Voided);
});

test('V12 raising the quantity of B after partial billing still ends with the discounts adding up to the order discount', function () {
    issuedInvoice($this->s, [$this->s['sj1']]);
    issuedInvoice($this->s, [$this->s['sj2']]);

    $order = app(RevisePurchaseOrder::class)->handle(
        $this->s['order']->fresh(), orderRevision($this->s['order']->fresh(), [$this->s['itemB']->id => ['quantity' => 5]]), 'More B', $this->s['sales'],
    );
    expect($order->subtotal)->toBe(11_666_665)->and($order->discount_amount)->toBe(100_001);

    $sj4 = app(IssueDeliveryNote::class)->handle(app(CreateDeliveryNoteDraft::class)->handle($order, [
        'document_date' => '2026-12-10', 'shipping_address' => 'x',
        'items' => [['purchase_order_item_id' => $this->s['itemB']->id, 'quantity' => 2]],
    ], $this->s['ppic']), $this->s['ppic']);
    issuedInvoice($this->s, [$this->s['sj3'], $sj4]);

    $active = Invoice::query()->whereIn('status', InvoiceDocumentStatus::active())->get();
    expect($active)->toHaveCount(3)->and($active->sum('discount_amount'))->toBe(100_001)
        ->and($this->s['itemB']->fresh()->invoiced_quantity)->toBe(5);
});

test('V13 a voided purchase order cannot get an invoice, made or issued', function () {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);
    $this->s['order']->forceFill(['status' => 'voided'])->save();

    expect(invoiceErrorKeys(fn () => invoiceDraft($this->s, [$this->s['sj2']])))->toBe(['purchase_order'])
        ->and(invoiceErrorKeys(fn () => app(IssueInvoice::class)->handle($draft, $this->s['finance'])))->toBe(['purchase_order'])
        ->and($draft->fresh()->number)->toBeNull();
});

test('V14 past the due date an invoice counts as overdue, a voided one does not', function () {
    $overdue = issuedInvoice($this->s, [$this->s['sj1']]);
    $voided = app(VoidInvoice::class)->handle(issuedInvoice($this->s, [$this->s['sj2']]), $this->s['finance'], 'Wrong');

    expect($overdue->isOverdue())->toBeFalse();

    $this->travelTo('2026-12-25 08:00:00');
    expect($overdue->fresh()->isOverdue())->toBeTrue()->and($voided->fresh()->isOverdue())->toBeFalse();
});

/**
 * @return array<string, mixed>
 */
function invoicePayload(array $scenario, array $notes, array $overrides = []): array
{
    return [
        'document_date' => '2026-12-10',
        'billing_address' => 'Jl. Tagih 1',
        'delivery_note_ids' => array_map(fn (DeliveryNote $note): int => $note->id, $notes),
        ...$overrides,
    ];
}

test('V1 over HTTP: finance makes, issues and sees the invoice with the breakdown', function () {
    app()->setLocale('id');
    $this->actingAs($this->s['finance']);
    $this->get(route('invoices.create', $this->s['order']))->assertOk()
        ->assertSee($this->s['sj1']->number)->assertSee('data-subtotal="4000000"', false);

    $this->post(route('invoices.store', $this->s['order']), invoicePayload($this->s, [$this->s['sj1']], ['grand_total' => 1, 'status' => 'issued', 'number' => 'FAKE', 'paid_amount' => '5']))
        ->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice)->status->toBe(InvoiceDocumentStatus::Draft)->number->toBeNull()->paid_amount->toBe(0);

    $this->post(route('invoices.issue', $invoice))->assertSessionHas('success');
    $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('INV-ACM/2026/12/001')
        ->assertSee('Rp 3.963.636')->assertSee('Rp 436.000')->assertSee('Rp 79.273')->assertSee('Rp 4.399.636')->assertSee('24/12/2026');
});

test('V7 over HTTP: after voiding INV-a the order offers to create an invoice again', function () {
    app()->setLocale('id');
    $a = issuedInvoice($this->s, [$this->s['sj1']]);
    issuedInvoice($this->s, [$this->s['sj2']]);
    issuedInvoice($this->s, [$this->s['sj3']]);
    $button = route('invoices.create', $this->s['order']);

    $this->actingAs($this->s['finance'])->get(route('purchase-orders.show', $this->s['order']))->assertDontSee($button)->assertSee('Lihat Invoice');

    $this->post(route('invoices.void', $a), ['void_reason' => 'Wrong'])->assertSessionHas('success');

    $this->get(route('purchase-orders.show', $this->s['order']))->assertSee($button)->assertSee('Buat Invoice');
});

test('V14 over HTTP: past the due date the overdue badge shows and the filter finds the invoice, voided ones excluded', function () {
    app()->setLocale('id');
    $overdue = issuedInvoice($this->s, [$this->s['sj1']]);
    $voided = app(VoidInvoice::class)->handle(issuedInvoice($this->s, [$this->s['sj2']]), $this->s['finance'], 'Wrong');
    $this->actingAs($this->s['finance']);

    $badge = 'data-overdue-badge';

    $this->get(route('invoices.show', $overdue))->assertDontSee($badge, false);
    $this->get(route('invoices.index'))->assertDontSee($badge, false);

    $this->travelTo('2026-12-25 08:00:00');
    $this->get(route('invoices.show', $overdue))->assertSee($badge, false)->assertSee('Lewat jatuh tempo');
    $this->get(route('invoices.show', $voided))->assertDontSee($badge, false);
    $this->get(route('invoices.index'))->assertSee($badge, false);
    expect(substr_count($this->get(route('invoices.index'))->getContent(), 'data-overdue-badge="data-overdue-badge"'))->toBe(1);

    $listed = $this->get(route('invoices.index', ['overdue' => '1']))->viewData('invoices');
    expect($listed->pluck('id')->all())->toBe([$overdue->id]);
});

test('A1 only finance changes invoices while sales and management only read', function (DefaultRole $role, bool $canWrite) {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    $this->get(route('invoices.index'))->assertOk();
    $this->get(route('invoices.show', $draft))->assertOk();

    if (! $canWrite) {
        $this->get(route('invoices.create', $this->s['order']))->assertForbidden();
        $this->get(route('invoices.edit', $draft))->assertForbidden();
        $this->get(route('invoices.show', $draft))->assertDontSee(route('invoices.issue', $draft))->assertDontSee(route('invoices.edit', $draft));

        foreach ([
            ['post', route('invoices.store', $this->s['order'])],
            ['put', route('invoices.update', $draft)],
            ['delete', route('invoices.destroy', $draft)],
            ['post', route('invoices.issue', $draft)],
            ['post', route('invoices.void', $draft)],
        ] as [$method, $url]) {
            expect($this->{$method}($url, invoicePayload($this->s, [$this->s['sj2']], ['void_reason' => 'x']))->status())->toBe(403, "{$method} {$url}");
        }

        expect($draft->fresh()->status)->toBe(InvoiceDocumentStatus::Draft);
        $this->assertDatabaseCount('invoices', 1);

        return;
    }

    $this->get(route('invoices.create', $this->s['order']))->assertOk();
    $this->get(route('invoices.edit', $draft))->assertOk();
    $this->put(route('invoices.update', $draft), invoicePayload($this->s, [$this->s['sj2']], ['billing_address' => 'Jl. Baru 9', 'notes' => 'Edited']))
        ->assertRedirect(route('invoices.show', $draft))->assertSessionHasNoErrors();
    expect($draft->fresh())->billing_address->toBe('Jl. Baru 9')->subtotal->toBe(6_333_333);
    $second = invoiceDraft($this->s, [$this->s['sj3']]);
    $this->delete(route('invoices.destroy', $second))->assertRedirect(route('invoices.index'))->assertSessionHas('success');
    $this->assertDatabaseMissing('invoices', ['id' => $second->id]);
    $this->post(route('invoices.issue', $draft))->assertSessionHas('success');
    $this->post(route('invoices.void', $draft), ['void_reason' => 'Wrong'])->assertSessionHas('success');
})->with([
    'finance' => [DefaultRole::Finance, true],
    'sales' => [DefaultRole::Sales, false],
    'management' => [DefaultRole::Management, false],
]);

// The phase 1 contract gives ppic no invoice permission at all (the QA brief lists ppic among the readers).
test('A1 users without invoice permissions get 403 on every route', function (?DefaultRole $role) {
    $draft = invoiceDraft($this->s, [$this->s['sj1']]);
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    $this->actingAs($user);

    foreach ([
        ['get', route('invoices.index')],
        ['get', route('invoices.show', $draft)],
        ['get', route('invoices.create', $this->s['order'])],
        ['get', route('invoices.edit', $draft)],
        ['post', route('invoices.store', $this->s['order'])],
        ['put', route('invoices.update', $draft)],
        ['delete', route('invoices.destroy', $draft)],
        ['post', route('invoices.issue', $draft)],
        ['post', route('invoices.void', $draft)],
    ] as [$method, $url]) {
        expect($this->{$method}($url)->status())->toBe(403, "{$method} {$url}");
    }
})->with(['no role' => [null], 'ppic' => [DefaultRole::Ppic]]);

test('M1 malformed input is rejected with a validation error, never a crash', function (string $field, mixed $value) {
    $payload = invoicePayload($this->s, [$this->s['sj1']]);
    data_set($payload, $field, $value);
    $this->actingAs($this->s['finance']);

    $this->postJson(route('invoices.store', $this->s['order']), $payload)->assertUnprocessable();
    $this->from(route('invoices.create', $this->s['order']))->followingRedirects()->post(route('invoices.store', $this->s['order']), $payload)->assertOk();

    $this->assertDatabaseCount('invoices', 0);
})->with([
    ['document_date', ['x']],
    ['billing_address', ['x']],
    ['notes', ['x']],
    ['delivery_note_ids', 'broken'],
    ['delivery_note_ids', [['1']]],
    ['delivery_note_ids', [[1, 2], [3]]],
    ['delivery_note_ids.0', ['1']],
]);

test('M1 foreign delivery note ids come back as an error on the form', function () {
    $other = DeliveryNote::factory()->issued()->create();
    $this->actingAs($this->s['finance']);

    $this->from(route('invoices.create', $this->s['order']))
        ->post(route('invoices.store', $this->s['order']), invoicePayload($this->s, [$this->s['sj1']], ['delivery_note_ids' => [$other->id, 999999]]))
        ->assertRedirect(route('invoices.create', $this->s['order']))
        ->assertSessionHasErrors(['delivery_note_ids.0', 'delivery_note_ids.1']);

    $this->assertDatabaseCount('invoices', 0);
});

test('M1 reasons must be strings', function (string $route) {
    $invoice = issuedInvoice($this->s, [$this->s['sj1']]);

    $this->actingAs($this->s['finance'])->postJson(route($route, $invoice), ['void_reason' => ['x']])->assertUnprocessable();

    expect($invoice->fresh()->status)->toBe(InvoiceDocumentStatus::Issued);
})->with(['invoices.void']);

test('V13 over HTTP: a voided purchase order shows an error instead of the invoice form', function () {
    $this->s['order']->forceFill(['status' => 'voided'])->save();
    $this->actingAs($this->s['finance']);

    $this->get(route('invoices.create', $this->s['order']))->assertRedirect(route('purchase-orders.show', $this->s['order']))->assertSessionHas('error');
    $this->post(route('invoices.store', $this->s['order']), invoicePayload($this->s, [$this->s['sj1']]))->assertSessionHasErrors('purchase_order');
});

<?php

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Models\DocumentCounter;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/ConcurrencySupport.php';

beforeEach(function () {
    prepareConcurrencyDatabase();
    $this->actors = concurrencyActors();
});

test('C1 four parallel issues of the same document type get unique, consecutive numbers', function () {
    $orders = collect(range(1, 4))->map(fn () => concurrencyDraftOrder($this->actors, 1));

    $outcomes = runConcurrently($orders->map(fn (PurchaseOrder $order): array => [
        'action' => 'issue_purchase_order', 'id' => $order->id, 'actor_id' => $this->actors['sales']->id,
    ])->all());

    $month = today()->format('Y/m');
    $expected = collect(range(1, 4))->map(fn (int $sequence): string => sprintf('PO-ACM/%s/%03d', $month, $sequence))->all();
    $numbers = PurchaseOrder::query()->pluck('number')->sort()->values()->all();

    expect(concurrencySuccessCount($outcomes))->toBe(4)
        ->and($numbers)->toBe($expected)
        ->and(collect($outcomes)->pluck('result')->sort()->values()->all())->toBe($expected)
        ->and(DocumentCounter::query()->where('document_type', 'PO')->value('last_number'))->toBe(4);
});

test('C2 two parallel delivery notes for the same remaining quantity never ship more than ordered', function () {
    $order = concurrencyIssuedOrder($this->actors, 10);
    $notes = [concurrencyDraftNote($this->actors, $order, 6), concurrencyDraftNote($this->actors, $order, 6)];

    $outcomes = runConcurrently(collect($notes)->map(fn (DeliveryNote $note): array => [
        'action' => 'issue_delivery_note', 'id' => $note->id, 'actor_id' => $this->actors['ppic']->id,
    ])->all());

    $rejected = collect($outcomes)->firstWhere('ok', false);
    $issuedQuantity = (int) DB::table('delivery_note_items')
        ->join('delivery_notes', 'delivery_notes.id', '=', 'delivery_note_items.delivery_note_id')
        ->where('delivery_notes.status', DeliveryNoteStatus::Issued->value)
        ->sum('delivery_note_items.quantity');

    expect(concurrencySuccessCount($outcomes))->toBe(1)
        ->and($rejected['exception'])->toBe(ValidationException::class)
        ->and($rejected['message'])->toContain(__('The quantity exceeds the remaining :remaining.', ['remaining' => 4]))
        ->and($issuedQuantity)->toBe(6)->toBeLessThanOrEqual(10)
        ->and(DeliveryNote::query()->where('status', DeliveryNoteStatus::Issued)->count())->toBe(1)
        ->and($order->items()->firstOrFail()->delivered_quantity)->toBe(6);
});

test('C3 two parallel verifications that together exceed the invoice verify only one payment', function () {
    $order = concurrencyIssuedOrder($this->actors, 1);
    $note = concurrencyIssuedNote($this->actors, $order, 1);
    $invoice = app(Container::class)->make(IssueInvoice::class)->handle(
        app(CreateInvoiceDraft::class)->handle($order, ['document_date' => today()->toDateString(), 'delivery_note_ids' => [$note->id]], $this->actors['finance']),
        $this->actors['finance'],
    );
    $payments = collect(range(1, 2))->map(fn () => Payment::factory()->create(['invoice_id' => $invoice->id, 'payment_date' => today()->toDateString(), 'amount' => 700_000]));

    $outcomes = runConcurrently($payments->map(fn (Payment $payment): array => [
        'action' => 'verify_payment', 'id' => $payment->id, 'actor_id' => $this->actors['finance']->id,
    ])->all());

    $invoice->refresh();

    expect($invoice->amount_due)->toBeLessThan(1_400_000)
        ->and(concurrencySuccessCount($outcomes))->toBe(1)
        ->and(Payment::query()->where('status', PaymentStatus::Verified)->count())->toBe(1)
        ->and(Payment::query()->where('status', PaymentStatus::Pending)->count())->toBe(1)
        ->and($invoice->paid_amount)->toBe(700_000)->toBeLessThanOrEqual($invoice->amount_due)
        ->and($invoice->status)->toBe(InvoiceDocumentStatus::PartiallyPaid)
        ->and(Payment::query()->whereNotNull('receipt_number')->count())->toBe(1);
});

test('C4 two parallel invoices for the same delivery note let only one through', function () {
    $order = concurrencyIssuedOrder($this->actors, 2);
    $note = concurrencyIssuedNote($this->actors, $order, 2);
    $drafts = collect(range(1, 2))->map(fn () => app(CreateInvoiceDraft::class)->handle($order, ['document_date' => today()->toDateString(), 'delivery_note_ids' => [$note->id]], $this->actors['finance']));

    $outcomes = runConcurrently($drafts->map(fn (Invoice $invoice): array => [
        'action' => 'issue_invoice', 'id' => $invoice->id, 'actor_id' => $this->actors['finance']->id,
    ])->all());

    expect(concurrencySuccessCount($outcomes))->toBe(1)
        ->and(Invoice::query()->where('status', InvoiceDocumentStatus::Issued)->count())->toBe(1)
        ->and(Invoice::query()->where('status', InvoiceDocumentStatus::Draft)->count())->toBe(1)
        ->and(DB::table('invoice_delivery_notes')->where('delivery_note_id', $note->id)->join('invoices', 'invoices.id', '=', 'invoice_delivery_notes.invoice_id')->whereIn('invoices.status', [InvoiceDocumentStatus::Issued->value])->count())->toBe(1)
        ->and($note->fresh()->invoice_status)->toBe(InvoiceStatus::Invoiced);
});

test('C5 a purchase order revision racing a delivery note keeps quantities and status consistent', function () {
    $order = concurrencyIssuedOrder($this->actors, 10);
    $note = concurrencyDraftNote($this->actors, $order, 7);
    $item = $order->items()->firstOrFail();
    $revision = [
        ...$order->only(['customer_po_number', 'payment_term_days', 'payment_terms_note', 'notes', 'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']),
        'items' => [['id' => $item->id, 'product_id' => $item->product_id, 'quantity' => 6, 'unit_price' => $item->unit_price, 'notes' => $item->notes]],
    ];

    $outcomes = runConcurrently([
        ['action' => 'issue_delivery_note', 'id' => $note->id, 'actor_id' => $this->actors['ppic']->id],
        ['action' => 'revise_purchase_order', 'id' => $order->id, 'actor_id' => $this->actors['sales']->id, 'data' => $revision],
    ]);

    $order->refresh();
    $item->refresh();

    // Shipping 7 and cutting the order to 6 exclude each other: whichever wins, the other is refused.
    expect(concurrencySuccessCount($outcomes))->toBe(1)
        ->and($item->delivered_quantity)->toBeLessThanOrEqual($item->quantity)
        ->and($order->status)->toBe(PurchaseOrderStatus::Issued)
        ->and($outcomes[0]['ok'] ? [$item->delivered_quantity, $item->quantity, $order->revision] : [$item->delivered_quantity, $item->quantity, $order->revision])
        ->toBeIn([[7, 10, 0], [0, 6, 1]]);
});

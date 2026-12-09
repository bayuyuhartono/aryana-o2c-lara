<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Actions\CreatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\IssuePurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Validation\ValidationException;

/**
 * Shared setup for the invoice tests, loaded with require_once.
 *
 * The QA data set: an issued order with line A (10 x 1,000,000) and B (3 x 333,333), fixed discount
 * 100,001, VAT 11% and income tax art. 23 2%, 14 days of payment term, and three issued delivery
 * notes: SJ1 = A 4, SJ2 = A 6 + B 1, SJ3 = B 2. Order subtotal 10,999,999.
 *
 * @param  array<string, mixed>  $orderOverrides  Replaces header fields of the order, e.g. a different discount.
 * @return array{order: PurchaseOrder, itemA: PurchaseOrderItem, itemB: PurchaseOrderItem, sj1: DeliveryNote, sj2: DeliveryNote, sj3: DeliveryNote, finance: User, ppic: User, sales: User, customer: Customer}
 */
function invoiceScenario(array $orderOverrides = []): array
{
    test()->travelTo('2026-12-10 10:00:00');
    test()->seed([RoleSeeder::class, TaxRateSeeder::class]);

    $finance = User::factory()->create()->assignRole(DefaultRole::Finance->value);
    $ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);
    $sales = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    $customer = Customer::factory()->create();
    $productA = Product::factory()->create();
    $productB = Product::factory()->create();

    $order = app(IssuePurchaseOrder::class)->handle(app(CreatePurchaseOrderDraft::class)->handle([
        'customer_id' => $customer->id,
        'document_date' => '2026-12-10',
        'payment_term_days' => 14,
        'discount_type' => 'nominal',
        'discount_value' => '100001',
        'apply_vat' => true,
        'apply_income_tax23' => true,
        ...$orderOverrides,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 10, 'unit_price' => 1_000_000],
            ['product_id' => $productB->id, 'quantity' => 3, 'unit_price' => 333_333],
        ],
    ], $sales), $sales);
    [$itemA, $itemB] = $order->items()->get()->all();

    $note = fn (array $lines): DeliveryNote => app(IssueDeliveryNote::class)->handle(
        app(CreateDeliveryNoteDraft::class)->handle($order, [
            'document_date' => '2026-12-10',
            'shipping_address' => 'Jl. Tujuan 1',
            'items' => array_map(fn (array $line): array => ['purchase_order_item_id' => $line[0]->id, 'quantity' => $line[1]], $lines),
        ], $ppic),
        $ppic,
    );

    return [
        'order' => $order,
        'itemA' => $itemA,
        'itemB' => $itemB,
        'sj1' => $note([[$itemA, 4]]),
        'sj2' => $note([[$itemA, 6], [$itemB, 1]]),
        'sj3' => $note([[$itemB, 2]]),
        'finance' => $finance,
        'ppic' => $ppic,
        'sales' => $sales,
        'customer' => $customer,
    ];
}

/**
 * @param  list<DeliveryNote>  $notes
 * @param  array<string, mixed>  $overrides
 */
function invoiceDraft(array $scenario, array $notes, array $overrides = []): Invoice
{
    return app(CreateInvoiceDraft::class)->handle($scenario['order'], [
        'document_date' => '2026-12-10',
        'delivery_note_ids' => array_map(fn (DeliveryNote $note): int => $note->id, $notes),
        ...$overrides,
    ], $scenario['finance']);
}

/**
 * @param  list<DeliveryNote>  $notes
 */
function issuedInvoice(array $scenario, array $notes, array $overrides = []): Invoice
{
    return app(IssueInvoice::class)->handle(invoiceDraft($scenario, $notes, $overrides), $scenario['finance']);
}

/**
 * Error keys of a failing action, or an empty list when it succeeds.
 *
 * @return list<string>
 */
function invoiceErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

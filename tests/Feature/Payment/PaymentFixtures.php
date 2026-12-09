<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Actions\RecordPayment;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Models\Payment;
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
 * Shared setup for the payment tests, loaded with require_once.
 *
 * The QA data set: an issued order with line A ($orderQuantity x 1,000,000, default 2, VAT 11%, no discount, 14 days),
 * SJ1 = A 1 and SJ2 = A 1 (both issued), INV1 for SJ1 and INV2 for SJ2, both issued with an amount
 * due of 1,110,000.
 *
 * @return array{order: PurchaseOrder, itemA: PurchaseOrderItem, sj1: DeliveryNote, sj2: DeliveryNote, inv1: Invoice, inv2: Invoice, finance: User, ppic: User, sales: User, management: User, customer: Customer}
 */
function paymentScenario(bool $invoiceSecond = true, int $orderQuantity = 2): array
{
    test()->travelTo('2026-12-10 10:00:00');
    test()->seed([RoleSeeder::class, TaxRateSeeder::class]);

    $finance = User::factory()->create()->assignRole(DefaultRole::Finance->value);
    $ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);
    $sales = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    $management = User::factory()->create()->assignRole(DefaultRole::Management->value);
    $customer = Customer::factory()->create();

    $order = app(IssuePurchaseOrder::class)->handle(app(CreatePurchaseOrderDraft::class)->handle([
        'customer_id' => $customer->id,
        'document_date' => '2026-12-10',
        'payment_term_days' => 14,
        'apply_vat' => true,
        'items' => [['product_id' => Product::factory()->create()->id, 'quantity' => $orderQuantity, 'unit_price' => 1_000_000]],
    ], $sales), $sales);
    $itemA = $order->items()->firstOrFail();

    $note = fn (): DeliveryNote => app(IssueDeliveryNote::class)->handle(
        app(CreateDeliveryNoteDraft::class)->handle($order, [
            'document_date' => '2026-12-10',
            'shipping_address' => 'Jl. Tujuan 1',
            'items' => [['purchase_order_item_id' => $itemA->id, 'quantity' => 1]],
        ], $ppic),
        $ppic,
    );
    $invoice = fn (DeliveryNote $deliveryNote): Invoice => app(IssueInvoice::class)->handle(
        app(CreateInvoiceDraft::class)->handle($order, ['document_date' => '2026-12-10', 'delivery_note_ids' => [$deliveryNote->id]], $finance),
        $finance,
    );

    $sj1 = $note();
    $sj2 = $note();
    $inv1 = $invoice($sj1);

    return [
        'order' => $order,
        'itemA' => $itemA,
        'sj1' => $sj1,
        'sj2' => $sj2,
        'inv1' => $inv1,
        'inv2' => $invoiceSecond ? $invoice($sj2) : $inv1,
        'finance' => $finance,
        'ppic' => $ppic,
        'sales' => $sales,
        'management' => $management,
        'customer' => $customer,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function pendingPayment(array $scenario, Invoice $invoice, int $amount, array $overrides = []): Payment
{
    return app(RecordPayment::class)->handle($invoice, [
        'payment_date' => '2026-12-10',
        'amount' => $amount,
        'method' => 'transfer',
        ...$overrides,
    ], $scenario['finance']);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function verifiedPayment(array $scenario, Invoice $invoice, int $amount, array $overrides = []): Payment
{
    return app(VerifyPayment::class)->handle(pendingPayment($scenario, $invoice, $amount, $overrides), $scenario['finance']);
}

/**
 * Error keys of a failing action, or an empty list when it succeeds.
 *
 * @return list<string>
 */
function paymentErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

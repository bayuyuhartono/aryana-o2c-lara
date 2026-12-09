<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed([RoleSeeder::class, TaxRateSeeder::class]);
    $this->customer = Customer::factory()->create(['company_name' => 'PT Pelanggan']);
    $this->pipe = Material::factory()->create(['latest_price' => 10_000]);
    $this->product = Product::factory()->withBom([$this->pipe->id => '2'])->create(['standard_price' => 100_000]);
});

function orderUser(?DefaultRole $role = DefaultRole::Sales): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @param  array<string, mixed>  $line
 * @return array<string, mixed>
 */
function orderPayload(array $overrides = [], array $line = []): array
{
    return [
        'customer_id' => test()->customer->id,
        'document_date' => '2026-12-09',
        'items' => [['product_id' => test()->product->id, 'quantity' => '10', 'unit_price' => '100000', ...$line]],
        ...$overrides,
    ];
}

/**
 * @return array<string, array{string, string}>
 */
function orderWrites(PurchaseOrder $order): array
{
    return [
        'store' => ['post', route('purchase-orders.store')],
        'update' => ['put', route('purchase-orders.update', $order)],
        'destroy' => ['delete', route('purchase-orders.destroy', $order)],
        'issue' => ['post', route('purchase-orders.issue', $order)],
        'void' => ['post', route('purchase-orders.void', $order)],
        'revise' => ['post', route('purchase-orders.revisions.store', $order)],
    ];
}

test('sales can create, issue, revise and void an order', function () {
    $this->actingAs(orderUser());
    $this->get(route('purchase-orders.create'))->assertOk()
        ->assertSee('id="po-items"', false)->assertSee('data-bom-reload', false)->assertDontSee('sync_bom_to_master');

    $this->post(route('purchase-orders.store'), orderPayload(['grand_total' => 1, 'status' => 'issued']))->assertSessionHasNoErrors();
    $order = PurchaseOrder::query()->sole();
    expect($order)->status->toBe(PurchaseOrderStatus::Draft)->grand_total->toBe(1_000_000)->material_cost_total->toBe(200_000);

    $this->get(route('purchase-orders.edit', $order))->assertOk();
    $this->post(route('purchase-orders.issue', $order))->assertSessionHas('success');
    $this->get(route('purchase-orders.show', $order))->assertOk()->assertSee('PO-ACM/2026/12/001')->assertSee('Rp 800.000');

    $item = $order->items()->sole();
    $this->get(route('purchase-orders.revise', $order))->assertOk()->assertSee('name="reason"', false);
    $this->post(route('purchase-orders.revisions.store', $order), orderPayload(['reason' => 'More units'], ['id' => $item->id, 'quantity' => '12']))
        ->assertSessionHasNoErrors()->assertSessionHas('success');

    $this->get(route('purchase-orders.show', $order))->assertSee('PO-ACM/2026/12/001-REV1')->assertSee('More units');
    $this->get(route('purchase-orders.revisions.show', [$order, $order->revisions()->sole()]))->assertOk()->assertSee('10 × Rp 100.000');

    $this->post(route('purchase-orders.void', $order), ['void_reason' => 'Cancelled'])->assertSessionHas('success');
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Voided);
});

test('ppic sees the sync box, ticked for new lines, and can edit the BOM', function () {
    $order = PurchaseOrder::factory()->create();
    $this->actingAs(orderUser(DefaultRole::Ppic));

    $this->get(route('purchase-orders.edit', $order))->assertOk()->assertSee('sync_bom_to_master');
    $this->put(route('purchase-orders.update', $order), orderPayload(['customer_id' => $order->customer_id], [
        'has_bom' => '1', 'sync_bom_to_master' => '1',
        'materials' => [['material_id' => $this->pipe->id, 'quantity_per_unit' => '3', 'unit_price' => '12000']],
    ]))->assertSessionHasNoErrors();

    $item = $order->items()->sole();
    expect($item->sync_bom_to_master)->toBeTrue()->and($item->materials->sole()->unit_price)->toBe(12_000)
        ->and($this->pipe->fresh()->latest_price)->toBe(10_000);
});

test('a manipulated sync flag from sales never reaches the master data', function () {
    $this->actingAs(orderUser());
    $this->post(route('purchase-orders.store'), orderPayload(line: [
        'has_bom' => '1', 'sync_bom_to_master' => '1',
        'materials' => [['material_id' => $this->pipe->id, 'quantity_per_unit' => '9', 'unit_price' => '99000']],
    ]));
    $order = PurchaseOrder::query()->sole();

    $this->post(route('purchase-orders.issue', $order))->assertSessionHas('success');

    expect($order->items()->sole()->sync_bom_to_master)->toBeFalse()
        ->and($this->pipe->fresh()->latest_price)->toBe(10_000)
        ->and($this->product->bomItems()->sole()->quantity)->toBe('2.0000');
});

test('removing every material is different from not sending the BOM', function (array $line, int $expected) {
    $this->actingAs(orderUser())->post(route('purchase-orders.store'), orderPayload(line: $line))->assertSessionHasNoErrors();

    expect(PurchaseOrder::query()->sole()->items()->sole()->materials()->count())->toBe($expected);
})->with(['not sent' => [[], 1], 'all removed' => [['has_bom' => '1'], 0]]);

test('read-only roles can view but not change orders', function (DefaultRole $role) {
    $order = PurchaseOrder::factory()->issued()->create();
    $this->actingAs(orderUser($role));

    $this->get(route('purchase-orders.index'))->assertOk()->assertDontSee(route('purchase-orders.create'));
    $this->get(route('purchase-orders.show', $order))->assertOk()
        ->assertDontSee(route('purchase-orders.revise', $order))
        ->assertDontSee(route('purchase-orders.void', $order));

    foreach (orderWrites($order) as $name => [$method, $url]) {
        expect($this->{$method}($url, orderPayload(['reason' => 'x', 'void_reason' => 'x']))->status())->toBe(403, $name);
    }

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Issued)->and(PurchaseOrder::query()->count())->toBe(1);
})->with([DefaultRole::Finance, DefaultRole::Management]);

test('ppic can revise but cannot create, delete or void', function () {
    $order = PurchaseOrder::factory()->issued()->create();
    $this->actingAs(orderUser(DefaultRole::Ppic));

    $this->get(route('purchase-orders.revise', $order))->assertOk();
    $this->get(route('purchase-orders.create'))->assertForbidden();

    foreach (['store', 'destroy', 'void'] as $name) {
        [$method, $url] = orderWrites($order)[$name];
        expect($this->{$method}($url, orderPayload(['void_reason' => 'x']))->status())->toBe(403, $name);
    }
});

test('a user without purchase order permissions gets 403', function () {
    $order = PurchaseOrder::factory()->create();
    $this->actingAs(orderUser(null));

    $this->get(route('purchase-orders.index'))->assertForbidden();
    $this->get(route('purchase-orders.show', $order))->assertForbidden();
});

test('manipulated requests on an issued order show an error and change nothing', function (string $name) {
    $order = PurchaseOrder::factory()->issued()->create();
    [$method, $url] = orderWrites($order)[$name];

    $this->actingAs(orderUser())->{$method}($url, orderPayload(['customer_id' => $order->customer_id]))
        ->assertRedirect(route('purchase-orders.show', $order))->assertSessionHas('error');

    expect($order->fresh())->status->toBe(PurchaseOrderStatus::Issued)->subtotal->toBe(1_000_000);
})->with(['update', 'issue']);

test('an issued order cannot be deleted even by a super admin', function () {
    $order = PurchaseOrder::factory()->issued()->create();

    $this->actingAs(orderUser(DefaultRole::SuperAdmin))->delete(route('purchase-orders.destroy', $order))->assertSessionHas('error');

    expect($order->fresh())->not->toBeNull();
});

test('users without sync permission are told that ticked lines will not be synced', function () {
    $order = PurchaseOrder::factory()->create();
    $order->items()->update(['sync_bom_to_master' => true]);
    $message = 'Sinkronisasi master tidak dijalankan karena Anda tidak punya hak.';

    $this->actingAs(orderUser())->get(route('purchase-orders.show', $order))->assertSee($message);
    $this->actingAs(orderUser(DefaultRole::Ppic))->get(route('purchase-orders.show', $order))->assertDontSee($message);
});

test('delivered and invoiced quantities in the request are ignored', function () {
    $this->actingAs(orderUser())->post(route('purchase-orders.store'), orderPayload(line: ['delivered_quantity' => '5', 'invoiced_quantity' => '5']));

    expect(PurchaseOrder::query()->sole()->items()->sole())->delivered_quantity->toBe(0)->invoiced_quantity->toBe(0);
});

test('a revision of another order cannot be opened through this order', function () {
    $order = PurchaseOrder::factory()->issued()->create();
    $other = PurchaseOrder::factory()->issued()->create();
    $revision = $other->revisions()->create(['revision' => 0, 'snapshot' => [], 'reason' => 'x', 'revised_at' => now()]);

    $this->actingAs(orderUser())->get(route('purchase-orders.revisions.show', [$order, $revision]))->assertNotFound();
});

test('an approved quotation offers to create the order and a converted one links to it', function () {
    $quotation = Quotation::factory()->approved()->create();
    $this->actingAs(orderUser());

    $this->get(route('quotations.show', $quotation))->assertSee('Buat PO');
    $this->post(route('quotations.purchase-order.store', $quotation))->assertSessionHas('success');
    $order = PurchaseOrder::query()->sole();

    expect($quotation->fresh()->status)->toBe(QuotationStatus::Converted);
    $this->get(route('quotations.show', $quotation))->assertSee('Lihat PO')->assertDontSee('Buat PO')
        ->assertDontSee(route('quotations.void', $quotation))->assertDontSee(route('quotations.approve', $quotation));
    $this->get(route('quotations.purchase-order.show', $quotation))->assertRedirect(route('purchase-orders.show', $order));
});

test('sales can delete a converted draft, which releases the quotation', function () {
    $quotation = Quotation::factory()->approved()->create();
    $this->actingAs(orderUser());
    $this->post(route('quotations.purchase-order.store', $quotation));
    $order = PurchaseOrder::query()->sole();

    $this->get(route('purchase-orders.show', $order))->assertSee('id="delete-order"', false);
    $this->delete(route('purchase-orders.destroy', $order))->assertRedirect(route('purchase-orders.index'));

    expect($quotation->fresh()->status)->toBe(QuotationStatus::Approved);
    $this->assertDatabaseCount('purchase_orders', 0);
});

test('users without purchase_order.create cannot convert', function () {
    $quotation = Quotation::factory()->approved()->create();

    $this->actingAs(orderUser(DefaultRole::Finance))->post(route('quotations.purchase-order.store', $quotation))->assertForbidden();

    $this->assertDatabaseCount('purchase_orders', 0);
});

test('malformed input is rejected, not crashed on', function (string $field, mixed $value) {
    $payload = orderPayload(['apply_discount' => '1', 'discount_type' => 'nominal', 'discount_value' => '1']);
    data_set($payload, $field, $value);
    $this->actingAs(orderUser(DefaultRole::SuperAdmin));

    $this->postJson(route('purchase-orders.store'), $payload)->assertUnprocessable();
    $this->from(route('purchase-orders.create'))->followingRedirects()->post(route('purchase-orders.store'), $payload)->assertOk();

    $this->assertDatabaseCount('purchase_orders', 0);
})->with([
    ['customer_id', ['1']],
    ['document_date', ['x']],
    ['customer_po_number', ['x']],
    ['notes', ['x']],
    ['discount_type', ['x']],
    ['discount_value', ['1']],
    ['discount_value', '1.50'],
    ['apply_discount', ['1']],
    ['apply_vat', ['1']],
    ['items', 'broken'],
    ['items', ['broken']],
    ['items.0.id', ['1']],
    ['items.0.product_id', ['1']],
    ['items.0.quantity', ['1']],
    ['items.0.unit_price', ['1']],
    ['items.0.sync_bom_to_master', ['1']],
    ['items.0.has_bom', ['1']],
    ['items.0.materials', 'broken'],
    ['items.0.materials', ['broken']],
    ['items.0.materials', [['material_id' => ['1'], 'quantity_per_unit' => '1', 'unit_price' => '1']]],
    ['items.0.materials', [['material_id' => '1', 'quantity_per_unit' => ['1'], 'unit_price' => '1']]],
    ['items.0.materials', [['material_id' => '1', 'quantity_per_unit' => '1', 'unit_price' => ['1']]]],
]);

test('the list can be filtered and ignores malformed filters', function (array $query, array $expected) {
    PurchaseOrder::factory()->issued()->create(['number' => 'PO-ACM/2026/11/001', 'document_date' => '2026-11-15', 'revision' => 1]);
    PurchaseOrder::factory()->voided()->create(['number' => 'PO-ACM/2026/12/001', 'document_date' => '2026-12-01', 'delivery_status' => 'fully_delivered']);

    $orders = $this->actingAs(orderUser())->get(route('purchase-orders.index', $query))->assertOk()->viewData('purchaseOrders');

    expect($orders->pluck('number')->all())->toBe($expected);
})->with([
    'revision number' => [['search' => 'PO-ACM/2026/11/001-REV1'], ['PO-ACM/2026/11/001']],
    'status' => [['status' => 'voided'], ['PO-ACM/2026/12/001']],
    'delivery status' => [['delivery_status' => 'fully_delivered'], ['PO-ACM/2026/12/001']],
    'date range' => [['date_to' => '2026-11-30'], ['PO-ACM/2026/11/001']],
    'arrays' => [['search' => ['x'], 'status' => ['x'], 'delivery_status' => ['x'], 'customer_id' => ['1']], ['PO-ACM/2026/12/001', 'PO-ACM/2026/11/001']],
]);

test('the sidebar links to purchase orders for readers', function () {
    $link = 'href="'.route('purchase-orders.index').'"';

    $this->actingAs(orderUser(DefaultRole::Finance))->get(route('dashboard'))->assertSee($link, false);
    $this->actingAs(orderUser(null))->get(route('dashboard'))->assertDontSee($link, false);
});

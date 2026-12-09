<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Material\Models\MaterialPriceHistory;
use App\Domains\Product\Models\Product;
use App\Domains\PurchaseOrder\Actions\ConvertQuotationToPurchaseOrder;
use App\Domains\PurchaseOrder\Actions\CreatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\DeletePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\IssuePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\UpdatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\VoidPurchaseOrder;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Actions\ApproveQuotation;
use App\Domains\Quotation\Actions\VoidQuotation;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed([RoleSeeder::class, TaxRateSeeder::class]);
    $this->sales = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    $this->ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);
    $this->customer = Customer::factory()->create(['company_name' => 'PT Original']);
    $this->pipe = Material::factory()->create(['code' => 'MAT-001', 'name' => 'Pipe', 'latest_price' => 10_000]);
    $this->wheel = Material::factory()->create(['code' => 'MAT-002', 'name' => 'Wheel', 'latest_price' => 5_000]);
    $this->product = Product::factory()->withBom([$this->pipe->id => '2', $this->wheel->id => '4'])->create(['standard_price' => 100_000]);
});

/**
 * @return array<string, mixed>
 */
function orderLine(array $overrides = []): array
{
    return ['product_id' => test()->product->id, 'quantity' => 10, 'unit_price' => 100_000, ...$overrides];
}

/**
 * @return array<string, mixed>
 */
function orderData(array $overrides = []): array
{
    return [
        'customer_id' => test()->customer->id,
        'document_date' => '2026-12-09',
        'items' => [orderLine()],
        ...$overrides,
    ];
}

/**
 * BOM rows for the pipe and wheel, optionally with changed values.
 *
 * @return list<array<string, mixed>>
 */
function bomRows(string $pipeQuantity = '2', int $pipePrice = 10_000): array
{
    return [
        ['material_id' => test()->pipe->id, 'quantity_per_unit' => $pipeQuantity, 'unit_price' => $pipePrice],
        ['material_id' => test()->wheel->id, 'quantity_per_unit' => '4', 'unit_price' => 5_000],
    ];
}

function draftOrder(array $overrides = [], ?User $actor = null): PurchaseOrder
{
    return app(CreatePurchaseOrderDraft::class)->handle(orderData($overrides), $actor ?? test()->sales);
}

function issuedOrder(array $overrides = [], ?User $actor = null): PurchaseOrder
{
    return app(IssuePurchaseOrder::class)->handle(draftOrder($overrides, $actor), $actor ?? test()->sales);
}

/**
 * Revision payload matching the current order, with the first line overridden.
 *
 * @return array<string, mixed>
 */
function revisionData(PurchaseOrder $order, array $line = [], array $header = []): array
{
    $items = $order->items()->get()->map(fn ($item): array => $item->only(['id', 'product_id', 'quantity', 'unit_price', 'notes']))->all();
    $items[0] = [...$items[0], ...$line];

    return [
        ...$order->only(['customer_po_number', 'payment_term_days', 'payment_terms_note', 'notes', 'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23']),
        'items' => $items,
        ...$header,
    ];
}

function revise(PurchaseOrder $order, array $data, ?User $actor = null): PurchaseOrder
{
    return app(RevisePurchaseOrder::class)->handle($order, $data, 'Customer request', $actor ?? test()->sales);
}

/**
 * @return list<string>
 */
function errorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

function approvedQuotation(): Quotation
{
    return Quotation::factory()->approved()->create(['customer_id' => test()->customer->id, 'payment_term_days' => 14]);
}

test('status transitions follow the contract', function (PurchaseOrderStatus $from, array $allowed) {
    foreach (PurchaseOrderStatus::cases() as $next) {
        expect($from->canTransitionTo($next))->toBe(in_array($next, $allowed, true));
    }
})->with([
    [PurchaseOrderStatus::Draft, [PurchaseOrderStatus::Issued]],
    [PurchaseOrderStatus::Issued, [PurchaseOrderStatus::Closed, PurchaseOrderStatus::Voided]],
    [PurchaseOrderStatus::Closed, [PurchaseOrderStatus::Issued]],
    [PurchaseOrderStatus::Voided, []],
]);

test('draft-only actions refuse other statuses', function (string $state, Closure $action) {
    $order = PurchaseOrder::factory()->{$state}()->create();

    expect(fn () => $action($order, $this->sales))->toThrow(InvalidStatusTransition::class);
})->with(['issued', 'closed', 'voided'])->with([
    'update' => [fn ($order, $user) => app(UpdatePurchaseOrderDraft::class)->handle($order, orderData(), $user)],
    'delete' => [fn ($order, $user) => app(DeletePurchaseOrderDraft::class)->handle($order, $user)],
    'issue' => [fn ($order, $user) => app(IssuePurchaseOrder::class)->handle($order, $user)],
]);

test('only issued orders can be revised or voided', function (string $state) {
    $order = PurchaseOrder::factory()->when($state !== 'draft', fn ($factory) => $factory->{$state}())->create();

    expect(fn () => revise($order, revisionData($order, ['quantity' => 11])))->toThrow(InvalidStatusTransition::class)
        ->and(fn () => app(VoidPurchaseOrder::class)->handle($order, $this->sales, 'x'))->toThrow(InvalidStatusTransition::class);
})->with(['draft', 'closed', 'voided']);

test('a new line pulls the BOM and latest prices, and totals and material cost are calculated', function () {
    $order = draftOrder([
        'items' => [orderLine(['line_subtotal' => 1])],
        'discount_type' => DiscountType::Nominal, 'discount_value' => '100000', 'apply_vat' => true, 'grand_total' => 1,
    ]);

    $item = $order->items()->sole();
    expect($item->materials->map->only(['material_code', 'quantity_per_unit', 'unit_price'])->all())->toEqual([
        ['material_code' => 'MAT-001', 'quantity_per_unit' => '2.0000', 'unit_price' => 10_000],
        ['material_code' => 'MAT-002', 'quantity_per_unit' => '4.0000', 'unit_price' => 5_000],
    ])
        ->and($order->fresh())->subtotal->toBe(1_000_000)->discount_amount->toBe(100_000)->vat_amount->toBe(99_000)
        ->grand_total->toBe(999_000)->material_cost_total->toBe(400_000)->number->toBeNull()
        ->and($order->fresh()->margin())->toBe(500_000);
});

test('material cost rounds each material line before multiplying by the quantity', function () {
    $order = draftOrder(['items' => [orderLine(['quantity' => 3, 'materials' => [
        ['material_id' => $this->pipe->id, 'quantity_per_unit' => '0.3333', 'unit_price' => 1_000],
        ['material_id' => $this->wheel->id, 'quantity_per_unit' => '0.0005', 'unit_price' => 1_000],
    ]])]]);

    expect($order->material_cost_total)->toBe(3 * (333 + 1));
});

test('users without sync_master never set the sync flag, even when they send it', function () {
    $bySales = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true])]]);
    $byPpic = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true])]], $this->ppic);

    expect($bySales->items()->sole()->sync_bom_to_master)->toBeFalse()
        ->and($byPpic->items()->sole()->sync_bom_to_master)->toBeTrue();
});

test('invalid BOM rows are rejected', function (Closure $rows, string $key) {
    expect(errorKeys(fn () => draftOrder(['items' => [orderLine(['materials' => $rows()])]])))->toContain($key);
})->with([
    'inactive material added' => [fn () => [['material_id' => Material::factory()->inactive()->create()->id, 'quantity_per_unit' => '1', 'unit_price' => 1]], 'items.0.materials.0.material_id'],
    'duplicate material' => [fn () => [bomRows()[0], bomRows()[0]], 'items.0.materials.1.material_id'],
    'zero quantity' => [fn () => [[...bomRows()[0], 'quantity_per_unit' => '0']], 'items.0.materials.0.quantity_per_unit'],
]);

test('updating a draft keeps line ids and an inactive material already on the line', function () {
    $order = draftOrder();
    $id = $order->items()->sole()->id;
    $this->pipe->update(['is_active' => false]);

    app(UpdatePurchaseOrderDraft::class)->handle($order, orderData(['items' => [orderLine(['id' => $id, 'quantity' => 12, 'materials' => bomRows('3')])]]), $this->sales);

    expect($order->items()->sole())->id->toBe($id)->quantity->toBe(12)
        ->and($order->items()->sole()->materials->first()->quantity_per_unit)->toBe('3.0000');
});

test('issuing assigns the number and snapshots that master changes do not affect', function () {
    $order = issuedOrder(['apply_vat' => true]);

    $this->customer->update(['company_name' => 'PT Renamed']);
    $this->pipe->forceFill(['latest_price' => 99_999, 'name' => 'Renamed'])->save();
    $this->product->bomItems()->delete();

    expect($order->fresh())->number->toBe('PO-ACM/2026/12/001')->display_number->toBe('PO-ACM/2026/12/001')
        ->status->toBe(PurchaseOrderStatus::Issued)->vat_rate->toBe('11.00')
        ->and($order->fresh()->customer_snapshot['company_name'])->toBe('PT Original')
        ->and($order->items()->sole()->materials->first())->material_name->toBe('Pipe')->unit_price->toBe(10_000);
});

test('issuing rejects an inactive customer or product without using a number', function () {
    $order = draftOrder();
    $this->customer->update(['is_active' => false]);
    $this->product->update(['is_active' => false]);

    expect(errorKeys(fn () => app(IssuePurchaseOrder::class)->handle($order, $this->sales)))->toBe(['customer_id', 'items.0.product_id']);
    $this->assertDatabaseCount('document_counters', 0);
});

test('issuing by a user with sync_master updates prices and the product template', function () {
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('3', 12_000)])]], $this->ppic);
    expect($this->pipe->fresh()->latest_price)->toBe(10_000);

    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    $history = MaterialPriceHistory::query()->sole();
    expect($this->pipe->fresh()->latest_price)->toBe(12_000)
        ->and($history)->source->toBe(PriceChangeSource::PurchaseOrder)->old_price->toBe(10_000)->changed_by->toBe($this->ppic->id)
        ->and($history->reference->is($order))->toBeTrue()
        ->and($this->product->bomItems()->where('material_id', $this->pipe->id)->sole()->quantity)->toBe('3.0000');
});

test('master data stays untouched without a ticked box or without permission', function (bool $ticked, string $issuer) {
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => $ticked, 'materials' => bomRows('3', 12_000)])]], $this->ppic);

    app(IssuePurchaseOrder::class)->handle($order, $this->{$issuer});

    expect($this->pipe->fresh()->latest_price)->toBe(10_000)
        ->and($this->product->bomItems()->where('material_id', $this->pipe->id)->sole()->quantity)->toBe('2.0000');
})->with([
    'unticked' => [false, 'ppic'],
    'ticked but issued by sales' => [true, 'sales'],
]);

test('two ticked lines whose changes disagree are rejected', function (array $first, array $second) {
    $order = draftOrder(['items' => [
        orderLine(['sync_bom_to_master' => true, 'materials' => bomRows(...$first)]),
        orderLine(['sync_bom_to_master' => true, 'materials' => bomRows(...$second)]),
    ]], $this->ppic);

    expect(errorKeys(fn () => app(IssuePurchaseOrder::class)->handle($order, $this->ppic)))->toBe(['items.1.sync_bom_to_master'])
        ->and($order->fresh())->status->toBe(PurchaseOrderStatus::Draft)->number->toBeNull()
        ->and($this->pipe->fresh()->latest_price)->toBe(10_000);
})->with([
    'quantity' => [['3', 10_000], ['5', 10_000]],
    'price' => [['2', 11_000], ['2', 12_000]],
]);

test('an untouched ticked line that differs from a changed one of the same product is rejected', function (string $first, string $second, string $errorKey) {
    $order = draftOrder(['items' => [
        orderLine(['sync_bom_to_master' => true, 'materials' => bomRows($first)]),
        orderLine(['sync_bom_to_master' => true, 'materials' => bomRows($second)]),
    ]], $this->ppic);

    expect(errorKeys(fn () => app(IssuePurchaseOrder::class)->handle($order, $this->ppic)))->toBe([$errorKey])
        ->and($order->fresh())->status->toBe(PurchaseOrderStatus::Draft)->number->toBeNull()
        ->and($this->product->bomItems()->where('material_id', $this->pipe->id)->sole()->quantity)->toBe('2.0000');
    $this->assertDatabaseCount('document_counters', 0);
})->with([
    'untouched first' => ['2', '3', 'items.0.sync_bom_to_master'],
    'untouched second' => ['3', '2', 'items.1.sync_bom_to_master'],
]);

test('ticked lines of one product with identical BOMs are synced', function () {
    $order = draftOrder(['items' => [
        orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('3')]),
        orderLine(['sync_bom_to_master' => true, 'materials' => array_reverse(bomRows('3.0000'))]),
    ]], $this->ppic);
    // The second line was already pulled with this BOM, so only the first one counts as changed.
    $order->items()->get()[1]->update(['baseline_bom' => [$this->pipe->id => '3', $this->wheel->id => '4']]);

    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    expect($this->product->bomItems()->where('material_id', $this->pipe->id)->sole()->quantity)->toBe('3.0000');
});

test('an unticked line of the same product is not compared', function () {
    $order = draftOrder(['items' => [
        orderLine(['sync_bom_to_master' => false, 'materials' => bomRows('9')]),
        orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('3')]),
    ]], $this->ppic);

    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    expect($this->product->bomItems()->where('material_id', $this->pipe->id)->sole()->quantity)->toBe('3.0000');
});

test('a master price rise after the order was prepared is not overwritten', function () {
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true])]], $this->ppic);
    $this->pipe->forceFill(['latest_price' => 20_000])->save();

    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    expect($this->pipe->fresh()->latest_price)->toBe(20_000)
        ->and($order->items()->sole()->materials->first()->unit_price)->toBe(10_000);
    $this->assertDatabaseCount('material_price_histories', 0);
});

test('1.5 and 1.5000 are the same quantity', function () {
    $this->product->bomItems()->where('material_id', $this->pipe->id)->update(['quantity' => '1.5']);
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('1.50')])]], $this->ppic);
    $this->product->bomItems()->where('material_id', $this->wheel->id)->update(['quantity' => '9']);

    // The line did not change its BOM, so the template edited by someone else is left alone.
    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    expect($this->product->bomItems()->where('material_id', $this->wheel->id)->sole()->quantity)->toBe('9.0000')
        ->and(Activity::query()->forEvent('bom_updated')->count())->toBe(0);
});

test('a structure sync is refused when the template changed, until the BOM is reloaded', function () {
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('3')])]], $this->ppic);
    $id = $order->items()->sole()->id;
    $this->product->bomItems()->where('material_id', $this->wheel->id)->update(['quantity' => '6']);

    expect(errorKeys(fn () => app(IssuePurchaseOrder::class)->handle($order, $this->ppic)))->toBe(['items.0.sync_bom_to_master']);

    app(UpdatePurchaseOrderDraft::class)->handle($order, orderData(['items' => [orderLine([
        'id' => $id, 'sync_bom_to_master' => true, 'reload_bom' => true,
        'materials' => [bomRows('7')[0], [...bomRows()[1], 'quantity_per_unit' => '6']],
    ])]]), $this->ppic);
    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    expect($this->product->bomItems()->where('material_id', $this->pipe->id)->sole()->quantity)->toBe('7.0000');
});

test('baselines follow what was synced', function () {
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('3', 12_000)])]], $this->ppic);

    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    $item = $order->items()->sole();
    expect($item->materials->first()->baseline_unit_price)->toBe(12_000)
        ->and($item->baseline_bom)->toEqual([$this->pipe->id => '3.0000', $this->wheel->id => '4.0000']);
});

test('converting copies the quotation, marks it converted and cannot be repeated', function () {
    $quotation = approvedQuotation();
    $line = $quotation->items()->sole();

    $order = app(ConvertQuotationToPurchaseOrder::class)->handle($quotation, $this->sales);

    expect($order->fresh())->status->toBe(PurchaseOrderStatus::Draft)->customer_id->toBe($this->customer->id)
        ->payment_term_days->toBe(14)->grand_total->toBe(1_000_000)
        ->and($order->items()->sole())->quotation_item_id->toBe($line->id)->unit_price->toBe($line->unit_price)
        ->and($quotation->fresh()->status)->toBe(QuotationStatus::Converted)
        ->and(errorKeys(fn () => app(ConvertQuotationToPurchaseOrder::class)->handle($quotation->fresh(), $this->sales)))->toBe(['quotation'])
        ->and(fn () => app(VoidQuotation::class)->handle($quotation->fresh(), $this->sales, 'x'))->toThrow(InvalidStatusTransition::class)
        ->and(fn () => app(ApproveQuotation::class)->handle($quotation->fresh(), $this->sales))->toThrow(InvalidStatusTransition::class);
});

test('only approved quotations can be converted', function (string $state) {
    $quotation = Quotation::factory()->when($state !== 'draft', fn ($factory) => $factory->{$state}())->create();

    expect(errorKeys(fn () => app(ConvertQuotationToPurchaseOrder::class)->handle($quotation, $this->sales)))->toBe(['quotation']);
})->with(['draft', 'sent', 'rejected', 'expired', 'voided']);

test('deleting the draft or voiding the order releases the quotation', function (bool $issueFirst) {
    $quotation = approvedQuotation();
    $order = app(ConvertQuotationToPurchaseOrder::class)->handle($quotation, $this->sales);

    if ($issueFirst) {
        $order = app(IssuePurchaseOrder::class)->handle($order, $this->sales);
        app(VoidPurchaseOrder::class)->handle($order, $this->sales, 'Cancelled');
    } else {
        app(DeletePurchaseOrderDraft::class)->handle($order, $this->sales);
    }

    expect($quotation->fresh()->status)->toBe(QuotationStatus::Approved)
        ->and(app(ConvertQuotationToPurchaseOrder::class)->handle($quotation->fresh(), $this->sales)->exists)->toBeTrue();
})->with(['draft deleted' => false, 'order voided' => true]);

test('voiding keeps the reason, requires no fulfilment and never reuses the number', function () {
    $order = app(VoidPurchaseOrder::class)->handle(issuedOrder(), $this->sales, 'Cancelled');

    expect($order)->status->toBe(PurchaseOrderStatus::Voided)->void_reason->toBe('Cancelled')
        ->and(issuedOrder()->number)->toBe('PO-ACM/2026/12/002');
});

test('an order with deliveries or invoices cannot be voided', function (int $delivered, int $invoiced) {
    $order = PurchaseOrder::factory()->issued()->withProgress($delivered, $invoiced)->create();

    expect(errorKeys(fn () => app(VoidPurchaseOrder::class)->handle($order, $this->sales, 'x')))->toBe(['void_reason'])
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Issued);
})->with(['delivered' => [1, 0], 'invoiced' => [0, 1]]);

test('a revision keeps the old version, line ids and number, and adds the suffix', function () {
    $order = issuedOrder(['apply_vat' => true]);
    $id = $order->items()->sole()->id;

    $revised = revise($order, revisionData($order, ['quantity' => 20]));

    $revision = $revised->revisions()->sole();
    expect($revised->fresh())->revision->toBe(1)->display_number->toBe('PO-ACM/2026/12/001-REV1')->number->toBe('PO-ACM/2026/12/001')
        ->subtotal->toBe(2_000_000)->material_cost_total->toBe(800_000)->vat_rate->toBe('11.00')
        ->and($revised->items()->sole()->id)->toBe($id)
        ->and($revision)->revision->toBe(0)->reason->toBe('Customer request')->revised_by->toBe($this->sales->id)
        ->and($revision->snapshot['header']['grand_total'])->toBe(1_110_000)
        ->and($revision->snapshot['items'][0]['quantity'])->toBe(10)
        ->and($revision->snapshot['items'][0]['materials'])->toHaveCount(2)
        ->and(Activity::query()->inLog('audit')->forEvent('revised')->sole()->causer->is($this->sales))->toBeTrue();
});

test('a revision can add and remove lines and change the BOM', function () {
    $order = issuedOrder(['items' => [orderLine(), orderLine(['quantity' => 1])]]);
    $kept = $order->items()->first();

    revise($order, revisionData($order, header: ['items' => [
        [...$kept->only(['id', 'product_id', 'quantity', 'unit_price']), 'materials' => bomRows('7')],
        orderLine(['quantity' => 3]),
    ]]));

    $items = $order->items()->get();
    expect($items)->toHaveCount(2)
        ->and($items[0]->id)->toBe($kept->id)
        ->and($items[0]->materials->first()->quantity_per_unit)->toBe('7.0000')
        ->and($items[1]->quantity)->toBe(3);
});

test('a revision without changes or without a reason is rejected', function () {
    $order = issuedOrder();

    expect(errorKeys(fn () => revise($order, revisionData($order))))->toBe(['items'])
        ->and(errorKeys(fn () => app(RevisePurchaseOrder::class)->handle($order, revisionData($order, ['quantity' => 11]), ' ', $this->sales)))->toBe(['reason'])
        ->and($order->fresh()->revision)->toBe(0);
    $this->assertDatabaseCount('purchase_order_revisions', 0);
});

test('resubmitting a revision with the same values in another notation creates nothing', function () {
    $order = issuedOrder(['discount_type' => 'percentage', 'discount_value' => '10', 'payment_term_days' => 30]);

    $data = revisionData($order, ['quantity' => '10', 'unit_price' => '100000', 'materials' => bomRows('2.00')], [
        'discount_type' => 'percentage', 'discount_value' => '10', 'payment_term_days' => '30', 'apply_vat' => '0',
    ]);

    expect(errorKeys(fn () => revise($order, $data)))->toBe(['items'])
        ->and($order->fresh()->revision)->toBe(0);
    $this->assertDatabaseCount('purchase_order_revisions', 0);
});

test('delivered and invoiced quantities limit what a revision may change', function (array $line, array $header, string $errorKey) {
    $order = PurchaseOrder::factory()->issued()->withProgress(delivered: 4, invoiced: 4)->create();

    expect(errorKeys(fn () => revise($order, revisionData($order, $line, $header))))->toContain($errorKey)
        ->and($order->fresh()->revision)->toBe(0);
})->with([
    'quantity below delivered' => [['quantity' => 3], [], 'items.0.quantity'],
    'price of an invoiced line' => [['unit_price' => 90_000], [], 'items.0.unit_price'],
    'discount when invoiced' => [[], ['discount_type' => 'nominal', 'discount_value' => '1'], 'discount_value'],
    'tax flag when invoiced' => [[], ['apply_vat' => true], 'discount_value'],
    'product of an existing line' => [['product_id' => 999999], [], 'items.0.product_id'],
]);

test('a delivered line cannot be removed', function () {
    $order = PurchaseOrder::factory()->issued()->withProgress(delivered: 1)->create();

    expect(errorKeys(fn () => revise($order, revisionData($order, header: ['items' => [orderLine()]]))))->toBe(['items']);
});

test('a quantity equal to the delivered quantity and an uninvoiced price change are allowed', function () {
    $order = PurchaseOrder::factory()->issued()->withProgress(delivered: 4)->create();

    revise($order, revisionData($order, ['quantity' => 4, 'unit_price' => 90_000]));

    expect($order->fresh()->subtotal)->toBe(360_000);
});

test('a revision syncs the master data for ticked lines', function () {
    $order = issuedOrder();

    revise($order, revisionData($order, ['materials' => bomRows('2', 15_000), 'sync_bom_to_master' => true]), $this->ppic);
    $this->assertDatabaseCount('material_price_histories', 1);

    expect($this->pipe->fresh()->latest_price)->toBe(15_000);
});

test('issue and void are written to the audit log', function () {
    $order = issuedOrder();
    app(VoidPurchaseOrder::class)->handle($order, $this->sales, 'Cancelled');

    $events = Activity::query()->inLog('audit')->forSubject($order)->whereIn('event', ['issued', 'voided'])->oldest('id')->pluck('event');

    expect($events->all())->toBe(['issued', 'voided']);
});

test('H1 issuing with a master-data sync records the price change and the BOM update with old and new values and the user', function () {
    $this->actingAs($this->ppic);
    $order = draftOrder(['items' => [orderLine(['sync_bom_to_master' => true, 'materials' => bomRows('3', 12_000)])]], $this->ppic);

    app(IssuePurchaseOrder::class)->handle($order, $this->ppic);

    $history = MaterialPriceHistory::query()->sole();
    expect($history)->old_price->toBe(10_000)->new_price->toBe(12_000)->changed_by->toBe($this->ppic->id)
        ->and($history->changed_at)->not->toBeNull();

    expectAuditTrail(auditEntry($this->pipe, 'updated'), $this->ppic, ['latest_price' => 10_000], ['latest_price' => 12_000]);

    $bom = auditEntry($this->product, 'bom_updated');
    expect($bom->causer->is($this->ppic))->toBeTrue()
        ->and($bom->created_at)->not->toBeNull()
        ->and(json_encode($bom->attribute_changes['old']['bom']))->toContain('"2.0000"')
        ->and(json_encode($bom->attribute_changes['attributes']['bom']))->toContain('"3.0000"');
});

test('H1 a revision records old and new content, the reason and the user, and syncs prices with history', function () {
    $this->actingAs($this->ppic);
    $order = issuedOrder();

    revise($order, revisionData($order, ['quantity' => 20, 'materials' => bomRows('2', 15_000), 'sync_bom_to_master' => true]), $this->ppic);

    $entry = auditEntry($order, 'revised');
    $old = $entry->attribute_changes['old'];
    $new = $entry->attribute_changes['attributes'];
    $pipe = fn (array $content): array => collect($content['items'][0]['materials'])->firstWhere('material_id', $this->pipe->id);

    expect($entry->causer->is($this->ppic))->toBeTrue()
        ->and($entry->created_at)->not->toBeNull()
        ->and($entry->created_at->diffInSeconds(now(), true))->toBeLessThan(5)
        ->and($new['reason'])->toBe('Customer request')
        ->and($old)->not->toHaveKey('reason')
        ->and($old['items'][0]['quantity'])->toBe(10)
        ->and($new['items'][0]['quantity'])->toBe(20)
        ->and($old['items'][0]['unit_price'])->toBe(100_000)
        ->and($new['items'][0]['unit_price'])->toBe(100_000)
        ->and($pipe($old)['unit_price'])->toBe(10_000)
        ->and($pipe($new)['unit_price'])->toBe(15_000);

    // Totals live in the stored revision snapshot (version before the change), not in the audit entry.
    expect($order->revisions()->sole()->snapshot['header']['grand_total'])->toBe(1_000_000)
        ->and($order->fresh()->grand_total)->toBe(2_000_000);

    $history = MaterialPriceHistory::query()->sole();
    expect($history)->old_price->toBe(10_000)->new_price->toBe(15_000)->changed_by->toBe($this->ppic->id);
    expectAuditTrail(auditEntry($this->pipe, 'updated'), $this->ppic, ['latest_price' => 10_000], ['latest_price' => 15_000]);
});

test('H2 voiding a purchase order is audited with the reason, the old and new status, the user and the time', function () {
    $order = issuedOrder();

    app(VoidPurchaseOrder::class)->handle($order, $this->sales, 'Cancelled');

    expectAuditTrail(auditEntry($order, 'voided'), $this->sales, ['status' => 'issued'], ['status' => 'voided', 'void_reason' => 'Cancelled']);
    expect(auditEntry($order, 'voided')->attribute_changes['attributes'])->toHaveKey('voided_at');
});

test('H2 voiding a purchase order requires a reason and leaves the order issued without one', function (string $reason) {
    $order = issuedOrder();

    expect(errorKeys(fn () => app(VoidPurchaseOrder::class)->handle($order, $this->sales, $reason)))->toBe(['void_reason'])
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Issued);
})->with(['empty' => '', 'blank' => '   ']);

test('H1 issuing a purchase order is audited with old and new status, the number, the user and the time', function () {
    $order = issuedOrder();

    expectAuditTrail(auditEntry($order, 'issued'), $this->sales, ['status' => 'draft'], ['status' => 'issued', 'number' => 'PO-ACM/2026/12/001']);
});

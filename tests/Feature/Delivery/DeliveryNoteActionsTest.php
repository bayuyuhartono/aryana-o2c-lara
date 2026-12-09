<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\DeleteDeliveryNoteDraft;
use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Actions\UpdateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\VoidDeliveryNote;
use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Events\DeliveredQuantitiesChanged;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Actions\RevisePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\VoidPurchaseOrder;
use App\Domains\PurchaseOrder\Enums\DeliveryStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed(RoleSeeder::class);
    $this->user = User::factory()->create()->assignRole(DefaultRole::Ppic->value);
    $this->order = PurchaseOrder::factory()->issued()->create();
    $this->orderItem = $this->order->items()->firstOrFail();
    $this->orderItem->update(['quantity' => 100]);
});

/**
 * @param  list<array<string, mixed>>|null  $items
 * @return array<string, mixed>
 */
function noteData(?array $items = null, array $overrides = []): array
{
    return [
        'document_date' => '2026-12-09',
        'shipping_address' => 'Jl. Tujuan 1',
        'vehicle_number' => 'B 1234 XYZ',
        'items' => $items ?? [['purchase_order_item_id' => test()->orderItem->id, 'quantity' => 40]],
        ...$overrides,
    ];
}

function draftNote(?array $items = null, ?PurchaseOrder $order = null): DeliveryNote
{
    return app(CreateDeliveryNoteDraft::class)->handle($order ?? test()->order, noteData($items), test()->user);
}

function issuedNote(int $quantity): DeliveryNote
{
    return app(IssueDeliveryNote::class)->handle(
        draftNote([['purchase_order_item_id' => test()->orderItem->id, 'quantity' => $quantity]]),
        test()->user,
    );
}

/**
 * @return list<string>
 */
function noteErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

test('status transitions follow the contract', function (DeliveryNoteStatus $from, array $allowed) {
    foreach (DeliveryNoteStatus::cases() as $next) {
        expect($from->canTransitionTo($next))->toBe(in_array($next, $allowed, true));
    }
})->with([
    [DeliveryNoteStatus::Draft, [DeliveryNoteStatus::Issued]],
    [DeliveryNoteStatus::Issued, [DeliveryNoteStatus::Voided]],
    [DeliveryNoteStatus::Voided, []],
]);

test('actions refuse illegal transitions', function (string $state, Closure $action) {
    $note = DeliveryNote::factory()->{$state}()->create();

    expect(fn () => $action($note, $this->user))->toThrow(InvalidStatusTransition::class);
})->with(['issued', 'voided'])->with([
    'update' => [fn ($note) => app(UpdateDeliveryNoteDraft::class)->handle($note, noteData())],
    'delete' => [fn ($note) => app(DeleteDeliveryNoteDraft::class)->handle($note)],
    'issue' => [fn ($note, $user) => app(IssueDeliveryNote::class)->handle($note, $user)],
]);

test('a draft note cannot be voided', function () {
    expect(fn () => app(VoidDeliveryNote::class)->handle(draftNote(), $this->user, 'x'))->toThrow(InvalidStatusTransition::class);
});

test('a draft has no number, takes the customer address by default and does not reduce the remaining quantity', function () {
    $note = app(CreateDeliveryNoteDraft::class)->handle($this->order, noteData(overrides: ['shipping_address' => '']), $this->user);

    expect($note->fresh())->number->toBeNull()->status->toBe(DeliveryNoteStatus::Draft)->customer_id->toBe($this->order->customer_id)
        ->shipping_address->toBe($this->order->customer->shipping_address)
        ->and($note->items()->sole())->product_code->toBe($this->orderItem->product_code)->quantity->toBe(40)
        ->and($this->orderItem->fresh()->delivered_quantity)->toBe(0);
});

test('lines with quantity zero are dropped and at least one line is required', function () {
    $other = $this->order->items()->create([
        'product_id' => $this->orderItem->product_id, 'product_code' => 'X', 'product_name' => 'X', 'quantity' => 5,
        'unit_price' => 1, 'line_subtotal' => 5, 'position' => 2,
    ]);

    $note = draftNote([
        ['purchase_order_item_id' => $this->orderItem->id, 'quantity' => 10],
        ['purchase_order_item_id' => $other->id, 'quantity' => 0],
    ]);

    expect($note->items()->count())->toBe(1)
        ->and(noteErrorKeys(fn () => draftNote([['purchase_order_item_id' => $this->orderItem->id, 'quantity' => 0]])))->toBe(['items']);
});

test('invalid draft lines are rejected', function (Closure $items, string $key) {
    expect(noteErrorKeys(fn () => draftNote($items())))->toContain($key);
})->with([
    'above the remaining quantity' => [fn () => [['purchase_order_item_id' => test()->orderItem->id, 'quantity' => 101]], 'items.0.quantity'],
    'a line of another order' => [fn () => [['purchase_order_item_id' => PurchaseOrder::factory()->issued()->create()->items()->firstOrFail()->id, 'quantity' => 1]], 'items.0.purchase_order_item_id'],
    'the same line twice' => [fn () => [['purchase_order_item_id' => test()->orderItem->id, 'quantity' => 1], ['purchase_order_item_id' => test()->orderItem->id, 'quantity' => 1]], 'items.1.purchase_order_item_id'],
]);

test('delivery notes can only be made and issued for an issued order', function (string $state) {
    $order = PurchaseOrder::factory()->when($state !== 'draft', fn ($factory) => $factory->{$state}())->create();
    $item = $order->items()->firstOrFail();

    expect(noteErrorKeys(fn () => draftNote([['purchase_order_item_id' => $item->id, 'quantity' => 1]], $order)))->toBe(['purchase_order']);
})->with(['draft', 'closed', 'voided']);

test('a draft whose order was voided meanwhile cannot be issued', function () {
    $note = draftNote();
    $this->order->forceFill(['status' => 'voided'])->save();

    expect(noteErrorKeys(fn () => app(IssueDeliveryNote::class)->handle($note, $this->user)))->toBe(['purchase_order'])
        ->and($note->fresh()->number)->toBeNull();
});

test('issuing assigns the number, snapshots the customer and updates the order', function () {
    $note = issuedNote(40);
    $this->order->customer->update(['company_name' => 'Renamed']);

    expect($note->fresh())->number->toBe('SJ-ACM/2026/12/001')->status->toBe(DeliveryNoteStatus::Issued)->issued_by->toBe($this->user->id)
        ->and($note->fresh()->customer_snapshot['company_name'])->not->toBe('Renamed')
        ->and($this->orderItem->fresh()->delivered_quantity)->toBe(40)
        ->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::PartiallyDelivered);
});

test('a partial delivery flow: 40 then 60 makes the order fully delivered and a third note is refused', function () {
    issuedNote(40);
    expect($this->orderItem->fresh()->delivered_quantity)->toBe(40);

    issuedNote(60);
    expect($this->orderItem->fresh()->delivered_quantity)->toBe(100)
        ->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::FullyDelivered)
        ->and(noteErrorKeys(fn () => draftNote([['purchase_order_item_id' => $this->orderItem->id, 'quantity' => 1]])))->toBe(['items.0.quantity']);
});

test('issuing above the remaining quantity is refused and uses no number', function () {
    issuedNote(60);
    $draft = DeliveryNote::factory()->create(['purchase_order_id' => $this->order->id]);
    $draft->items()->update(['quantity' => 41]);

    expect(noteErrorKeys(fn () => app(IssueDeliveryNote::class)->handle($draft, $this->user)))->toBe(['items.0.quantity']);

    $draft->items()->update(['quantity' => 40]);
    expect(app(IssueDeliveryNote::class)->handle($draft, $this->user)->number)->toBe('SJ-ACM/2026/12/002');
});

test('two drafts competing for the same remainder: the second one fails at issue', function () {
    $first = draftNote([['purchase_order_item_id' => $this->orderItem->id, 'quantity' => 70]]);
    $second = draftNote([['purchase_order_item_id' => $this->orderItem->id, 'quantity' => 70]]);

    app(IssueDeliveryNote::class)->handle($first, $this->user);

    expect(noteErrorKeys(fn () => app(IssueDeliveryNote::class)->handle($second, $this->user)))->toBe(['items.0.quantity'])
        ->and($second->fresh())->status->toBe(DeliveryNoteStatus::Draft)->number->toBeNull()
        ->and($this->orderItem->fresh()->delivered_quantity)->toBe(70);
    $this->assertDatabaseCount('document_counters', 1);
});

test('voiding returns the quantity and lowers the delivery status', function () {
    $first = issuedNote(40);
    $second = issuedNote(60);
    expect($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::FullyDelivered);

    app(VoidDeliveryNote::class)->handle($second, $this->user, 'Wrong goods');
    expect($this->orderItem->fresh()->delivered_quantity)->toBe(40)->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::PartiallyDelivered);

    $voided = app(VoidDeliveryNote::class)->handle($first, $this->user, 'Wrong goods');
    expect($this->orderItem->fresh()->delivered_quantity)->toBe(0)
        ->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::NotDelivered)
        ->and($voided)->void_reason->toBe('Wrong goods')->voided_by->toBe($this->user->id)
        ->and(issuedNote(100)->number)->toBe('SJ-ACM/2026/12/003');
});

test('voiding needs a reason and is refused for an invoiced note', function () {
    $note = issuedNote(40);

    expect(noteErrorKeys(fn () => app(VoidDeliveryNote::class)->handle($note, $this->user, ' ')))->toBe(['void_reason']);

    $note->forceFill(['invoice_status' => 'invoiced'])->save();
    expect(noteErrorKeys(fn () => app(VoidDeliveryNote::class)->handle($note, $this->user, 'x')))->toBe(['void_reason'])
        ->and($note->fresh()->status)->toBe(DeliveryNoteStatus::Issued)
        ->and($this->orderItem->fresh()->delivered_quantity)->toBe(40);
});

test('a PO revision cannot go below the delivered quantity, and an order with a delivery cannot be voided', function () {
    issuedNote(40);
    $order = $this->order->fresh();
    $revision = [
        'items' => [['id' => $this->orderItem->id, 'product_id' => $this->orderItem->product_id, 'quantity' => 39, 'unit_price' => 100_000]],
    ];

    expect(noteErrorKeys(fn () => app(RevisePurchaseOrder::class)->handle($order, $revision, 'Less', $this->user)))->toBe(['items.0.quantity'])
        ->and(noteErrorKeys(fn () => app(VoidPurchaseOrder::class)->handle($order, $this->user, 'Cancel')))->toBe(['void_reason']);

    $revision['items'][0]['quantity'] = 40;
    app(RevisePurchaseOrder::class)->handle($order, $revision, 'Exactly delivered', $this->user);
    expect($this->order->fresh()->revision)->toBe(1);
});

test('a draft pointing at a line removed by a PO revision cannot be issued', function () {
    $second = $this->order->items()->create([
        'product_id' => $this->orderItem->product_id, 'product_code' => 'X', 'product_name' => 'X', 'quantity' => 5,
        'unit_price' => 1, 'line_subtotal' => 5, 'position' => 2,
    ]);
    $draft = draftNote([['purchase_order_item_id' => $second->id, 'quantity' => 2]]);

    app(RevisePurchaseOrder::class)->handle($this->order->fresh(), [
        'items' => [['id' => $this->orderItem->id, 'product_id' => $this->orderItem->product_id, 'quantity' => 100, 'unit_price' => 100_000, 'notes' => 'kept']],
    ], 'Drop the second line', $this->user);

    expect($draft->items()->sole()->purchase_order_item_id)->toBeNull()
        ->and(noteErrorKeys(fn () => app(IssueDeliveryNote::class)->handle($draft, $this->user)))->toBe(['items.0.quantity'])
        ->and($draft->fresh()->number)->toBeNull();

    try {
        app(IssueDeliveryNote::class)->handle($draft, $this->user);
    } catch (ValidationException $exception) {
        expect($exception->errors()['items.0.quantity'][0])->toBe(__('This line no longer exists on the purchase order.'));
    }
});

test('the listener is idempotent: the same totals twice change nothing and audit nothing', function () {
    issuedNote(40);
    $event = new DeliveredQuantitiesChanged($this->order->id, [$this->orderItem->id => 40]);
    $before = Activity::query()->forEvent('delivery_status_changed')->count();

    event($event);
    event($event);

    expect($this->orderItem->fresh()->delivered_quantity)->toBe(40)
        ->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::PartiallyDelivered)
        ->and(Activity::query()->forEvent('delivery_status_changed')->count())->toBe($before);
});

test('only a change of delivery status is audited on the order', function () {
    issuedNote(40);
    issuedNote(10);
    issuedNote(50);

    $events = Activity::query()->forSubject($this->order)->forEvent('delivery_status_changed')->oldest('id')->get();

    expect($events->map(fn ($activity) => $activity->attribute_changes['attributes']['delivery_status'])->all())->toBe(['partially_delivered', 'fully_delivered']);
});

test('a failing listener rolls the whole issue back and uses no number', function () {
    $draft = draftNote();
    Event::listen(DeliveredQuantitiesChanged::class, fn () => throw new RuntimeException('boom'));

    expect(fn () => app(IssueDeliveryNote::class)->handle($draft, $this->user))->toThrow(RuntimeException::class);

    expect($draft->fresh())->status->toBe(DeliveryNoteStatus::Draft)->number->toBeNull()
        ->and($this->orderItem->fresh()->delivered_quantity)->toBe(0)
        ->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::NotDelivered);
    $this->assertDatabaseCount('document_counters', 0);
});

test('issue and void are written to the audit log', function () {
    $note = issuedNote(40);
    app(VoidDeliveryNote::class)->handle($note, $this->user, 'Wrong goods');

    $activities = Activity::query()->forSubject($note)->whereIn('event', ['issued', 'voided'])->oldest('id')->get();

    expect($activities->pluck('event')->all())->toBe(['issued', 'voided'])
        ->and($activities[0]->causer->is($this->user))->toBeTrue()
        ->and($activities[0]->attribute_changes['attributes']['number'])->toBe('SJ-ACM/2026/12/001');
});

test('a revision recalculates the delivery status', function (int $delivered, int $newQuantity, bool $addLine, DeliveryStatus $before, DeliveryStatus $after) {
    $this->orderItem->forceFill(['quantity' => 10])->save();

    if ($delivered > 0) {
        issuedNote($delivered);
    }

    $order = $this->order->fresh();
    $items = [['id' => $this->orderItem->id, 'product_id' => $this->orderItem->product_id, 'quantity' => $newQuantity, 'unit_price' => 100_000]];

    if ($addLine) {
        $items[] = ['product_id' => $this->orderItem->product_id, 'quantity' => 5, 'unit_price' => 1];
    }

    expect($order->delivery_status)->toBe($before);
    $order = app(RevisePurchaseOrder::class)->handle($order->fresh(), ['items' => $items], 'Change', $this->user);

    expect($order->fresh()->delivery_status)->toBe($after);
})->with([
    'fully delivered, quantity up' => [10, 20, false, DeliveryStatus::FullyDelivered, DeliveryStatus::PartiallyDelivered],
    'partially delivered, quantity down to the delivered one' => [4, 4, false, DeliveryStatus::PartiallyDelivered, DeliveryStatus::FullyDelivered],
    'fully delivered, a line added' => [10, 10, true, DeliveryStatus::FullyDelivered, DeliveryStatus::PartiallyDelivered],
    'not delivered stays so' => [0, 20, false, DeliveryStatus::NotDelivered, DeliveryStatus::NotDelivered],
]);

test('H1 issuing a delivery note is audited with old and new status, the number, the user and the time', function () {
    $note = issuedNote(40);

    expectAuditTrail(auditEntry($note, 'issued'), $this->user, ['status' => 'draft'], ['status' => 'issued', 'number' => 'SJ-ACM/2026/12/001']);
});

test('H2 voiding a delivery note is audited with the reason, old and new status, the user and the time', function () {
    $note = issuedNote(40);

    app(VoidDeliveryNote::class)->handle($note, $this->user, 'Wrong goods');

    expectAuditTrail(auditEntry($note, 'voided'), $this->user, ['status' => 'issued'], ['status' => 'voided', 'void_reason' => 'Wrong goods']);
    expect(auditEntry($note, 'voided')->attribute_changes['attributes'])->toHaveKeys(['voided_at', 'voided_by']);
});

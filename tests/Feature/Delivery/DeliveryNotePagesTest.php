<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Enums\DeliveryStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed(RoleSeeder::class);
    $this->order = PurchaseOrder::factory()->issued()->create();
    $this->orderItem = $this->order->items()->firstOrFail();
});

function noteUser(?DefaultRole $role = DefaultRole::Ppic): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function notePayload(array $overrides = [], int $quantity = 4): array
{
    return [
        'document_date' => '2026-12-09',
        'shipping_address' => 'Jl. Tujuan 1',
        'driver_name' => 'Pak Budi',
        'items' => [['purchase_order_item_id' => test()->orderItem->id, 'quantity' => (string) $quantity]],
        ...$overrides,
    ];
}

/**
 * @return array<string, array{string, string}>
 */
function noteWrites(DeliveryNote $note): array
{
    return [
        'store' => ['post', route('delivery-notes.store', $note->purchase_order_id)],
        'update' => ['put', route('delivery-notes.update', $note)],
        'destroy' => ['delete', route('delivery-notes.destroy', $note)],
        'issue' => ['post', route('delivery-notes.issue', $note)],
        'void' => ['post', route('delivery-notes.void', $note)],
    ];
}

test('guests are redirected to login', function () {
    $this->get(route('delivery-notes.index'))->assertRedirect(route('login'));
});

test('ppic can make, issue and void a delivery note and the order follows', function () {
    $this->actingAs(noteUser());
    $this->get(route('delivery-notes.create', $this->order))->assertOk()->assertSee('value="10"', false);

    $this->post(route('delivery-notes.store', $this->order), notePayload(['status' => 'issued', 'number' => 'FAKE', 'invoice_status' => 'invoiced'], 6))
        ->assertSessionHasNoErrors();
    $note = DeliveryNote::query()->sole();
    expect($note)->status->toBe(DeliveryNoteStatus::Draft)->number->toBeNull()->invoice_status->value->toBe('uninvoiced');

    $this->get(route('delivery-notes.edit', $note))->assertOk();
    $this->post(route('delivery-notes.issue', $note))->assertSessionHas('success');
    $this->get(route('delivery-notes.show', $note))->assertOk()->assertSee('SJ-ACM/2026/12/001')->assertSee('Pak Budi')->assertDontSee('Rp');

    expect($this->orderItem->fresh()->delivered_quantity)->toBe(6)->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::PartiallyDelivered);
    $this->get(route('purchase-orders.show', $this->order))->assertSee('Sisa: 4')->assertSee('Buat Surat Jalan');

    $this->post(route('delivery-notes.void', $note), ['void_reason' => 'Wrong goods'])->assertSessionHas('success');
    expect($this->orderItem->fresh()->delivered_quantity)->toBe(0)->and($this->order->fresh()->delivery_status)->toBe(DeliveryStatus::NotDelivered);
});

test('a quantity above the remaining one is shown as an error, at save and at issue', function () {
    $this->actingAs(noteUser());

    $this->post(route('delivery-notes.store', $this->order), notePayload(quantity: 11))->assertSessionHasErrors('items.0.quantity');
    $this->assertDatabaseCount('delivery_notes', 0);

    $draft = DeliveryNote::factory()->create(['purchase_order_id' => $this->order->id]);
    $draft->items()->update(['quantity' => 11]);
    $this->from(route('delivery-notes.show', $draft))->followingRedirects()->post(route('delivery-notes.issue', $draft))->assertSee('Jumlah melebihi sisa 10.');
});

test('read-only roles can view but not change delivery notes', function (DefaultRole $role) {
    $note = DeliveryNote::factory()->issued()->create(['purchase_order_id' => $this->order->id]);
    $this->actingAs(noteUser($role));

    $this->get(route('delivery-notes.index'))->assertOk()->assertSee($note->number);
    $this->get(route('delivery-notes.show', $note))->assertOk()
        ->assertDontSee(route('delivery-notes.void', $note))->assertDontSee(route('delivery-notes.edit', $note));
    $this->get(route('delivery-notes.create', $this->order))->assertForbidden();

    foreach (noteWrites($note) as $name => [$method, $url]) {
        expect($this->{$method}($url, notePayload(['void_reason' => 'x']))->status())->toBe(403, $name);
    }

    expect($note->fresh()->status)->toBe(DeliveryNoteStatus::Issued)->and(DeliveryNote::query()->count())->toBe(1);
})->with([DefaultRole::Finance, DefaultRole::Management]);

test('sales can only read delivery notes', function () {
    $note = DeliveryNote::factory()->create(['purchase_order_id' => $this->order->id]);
    $this->actingAs(noteUser(DefaultRole::Sales));

    $this->get(route('delivery-notes.show', $note))->assertOk();
    $this->post(route('delivery-notes.issue', $note))->assertForbidden();
    $this->get(route('purchase-orders.show', $this->order))->assertDontSee(route('delivery-notes.create', $this->order));
});

test('a user without delivery permissions gets 403', function () {
    $note = DeliveryNote::factory()->create(['purchase_order_id' => $this->order->id]);
    $this->actingAs(noteUser(null));

    $this->get(route('delivery-notes.index'))->assertForbidden();
    $this->get(route('delivery-notes.show', $note))->assertForbidden();
});

test('manipulated requests on an issued note show an error and change nothing', function (string $name) {
    $note = DeliveryNote::factory()->issued()->create(['purchase_order_id' => $this->order->id]);
    [$method, $url] = noteWrites($note)[$name];

    $this->actingAs(noteUser(DefaultRole::SuperAdmin))->{$method}($url, notePayload())
        ->assertRedirect(route('delivery-notes.show', $note))->assertSessionHas('error');

    expect($note->fresh()->status)->toBe(DeliveryNoteStatus::Issued);
})->with(['update', 'destroy', 'issue']);

test('a note for an order that is not issued cannot be started', function () {
    $draftOrder = PurchaseOrder::factory()->create();
    $this->actingAs(noteUser());

    $this->get(route('delivery-notes.create', $draftOrder))->assertRedirect(route('purchase-orders.show', $draftOrder));
    $this->post(route('delivery-notes.store', $draftOrder), notePayload(['items' => [['purchase_order_item_id' => $draftOrder->items()->firstOrFail()->id, 'quantity' => '1']]]))
        ->assertSessionHasErrors('purchase_order');
});

test('the create button follows the remaining quantity', function () {
    $this->actingAs(noteUser());
    $button = route('delivery-notes.create', $this->order);

    $this->get(route('purchase-orders.show', $this->order))->assertSee($button);

    $this->orderItem->forceFill(['delivered_quantity' => 10])->save();
    $this->get(route('purchase-orders.show', $this->order))->assertDontSee($button);
});

test('malformed input is rejected, not crashed on', function (string $field, mixed $value) {
    $payload = notePayload();
    data_set($payload, $field, $value);
    $this->actingAs(noteUser());

    $this->postJson(route('delivery-notes.store', $this->order), $payload)->assertUnprocessable();
    $this->from(route('delivery-notes.create', $this->order))->followingRedirects()->post(route('delivery-notes.store', $this->order), $payload)->assertOk();

    $this->assertDatabaseCount('delivery_notes', 0);
})->with([
    ['document_date', ['x']],
    ['shipping_address', ['x']],
    ['vehicle_number', ['x']],
    ['driver_name', ['x']],
    ['recipient_name', ['x']],
    ['notes', ['x']],
    ['items', 'broken'],
    ['items', ['broken']],
    ['items.0.purchase_order_item_id', ['1']],
    ['items.0.quantity', ['1']],
    ['items.0.notes', ['x']],
]);

test('malformed void reasons are rejected', function () {
    $note = DeliveryNote::factory()->issued()->create(['purchase_order_id' => $this->order->id]);

    $this->actingAs(noteUser())->postJson(route('delivery-notes.void', $note), ['void_reason' => ['x']])->assertUnprocessable();

    expect($note->fresh()->status)->toBe(DeliveryNoteStatus::Issued);
});

test('the list can be filtered and ignores malformed filters', function (Closure $query, array $expected) {
    $other = PurchaseOrder::factory()->issued()->create(['number' => 'PO-ACM/2026/11/001']);
    DeliveryNote::factory()->issued()->invoiced()->create(['number' => 'SJ-ACM/2026/11/001', 'purchase_order_id' => $other->id, 'document_date' => '2026-11-15']);
    DeliveryNote::factory()->voided()->create(['number' => 'SJ-ACM/2026/12/001', 'purchase_order_id' => $this->order->id, 'document_date' => '2026-12-01']);

    $notes = $this->actingAs(noteUser())->get(route('delivery-notes.index', $query()))->assertOk()->viewData('deliveryNotes');

    expect($notes->pluck('number')->all())->toBe($expected);
})->with([
    'all' => [fn () => [], ['SJ-ACM/2026/12/001', 'SJ-ACM/2026/11/001']],
    'order' => [fn () => ['purchase_order_id' => test()->order->id], ['SJ-ACM/2026/12/001']],
    'po number' => [fn () => ['po_number' => 'PO-ACM/2026/11/001'], ['SJ-ACM/2026/11/001']],
    'note number' => [fn () => ['search' => '2026/11'], ['SJ-ACM/2026/11/001']],
    'status' => [fn () => ['status' => 'voided'], ['SJ-ACM/2026/12/001']],
    'invoice status' => [fn () => ['invoice_status' => 'invoiced'], ['SJ-ACM/2026/11/001']],
    'date range' => [fn () => ['date_to' => '2026-11-30'], ['SJ-ACM/2026/11/001']],
    'arrays' => [fn () => ['search' => ['x'], 'po_number' => ['x'], 'purchase_order_id' => ['1'], 'status' => ['x'], 'customer_id' => ['1']], ['SJ-ACM/2026/12/001', 'SJ-ACM/2026/11/001']],
]);

test('the sidebar links to delivery notes for readers', function () {
    $link = 'href="'.route('delivery-notes.index').'"';

    $this->actingAs(noteUser(DefaultRole::Finance))->get(route('dashboard'))->assertSee($link, false);
    $this->actingAs(noteUser(null))->get(route('dashboard'))->assertDontSee($link, false);
});

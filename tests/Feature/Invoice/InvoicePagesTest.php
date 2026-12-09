<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/InvoiceFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->order = PurchaseOrder::factory()->issued()->create();
    $this->seed(RoleSeeder::class);
});

function invoiceUser(?DefaultRole $role = DefaultRole::Finance): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @return array<string, array{string, string}>
 */
function invoiceWrites(Invoice $invoice): array
{
    return [
        'store' => ['post', route('invoices.store', $invoice->purchase_order_id)],
        'update' => ['put', route('invoices.update', $invoice)],
        'destroy' => ['delete', route('invoices.destroy', $invoice)],
        'issue' => ['post', route('invoices.issue', $invoice)],
        'void' => ['post', route('invoices.void', $invoice)],
    ];
}

test('the invoice pages require login', function () {
    $this->get(route('invoices.index'))->assertRedirect(route('login'));
});

test('a draft invoice shows an estimate and the amount to pay label', function () {
    $invoice = Invoice::factory()->create(['purchase_order_id' => $this->order->id]);

    $this->actingAs(invoiceUser())->get(route('invoices.show', $invoice))->assertOk()
        ->assertSee('perkiraan')->assertSee('Jumlah yang harus dibayar')->assertSee('Surat Jalan');
});

test('the manual malformed delivery note inputs never crash', function (mixed $value) {
    $invoice = Invoice::factory()->create(['purchase_order_id' => $this->order->id]);
    $payload = ['document_date' => '2026-12-10', 'billing_address' => 'x', 'delivery_note_ids' => $value];
    $this->actingAs(invoiceUser());

    $this->postJson(route('invoices.store', $this->order), $payload)->assertUnprocessable();
    $this->from(route('invoices.create', $this->order))->followingRedirects()->post(route('invoices.store', $this->order), $payload)->assertOk();
    $this->putJson(route('invoices.update', $invoice), $payload)->assertUnprocessable();

    expect(Invoice::query()->count())->toBe(1);
})->with(['string' => 'x', 'nested' => [[['1']]], 'array of arrays' => [[[1], [2]]], 'duplicates' => [[1, 1]], 'letters' => [['a']]]);

test('the sidebar links to invoices for readers', function () {
    $link = 'href="'.route('invoices.index').'"';

    $this->actingAs(invoiceUser(DefaultRole::Management))->get(route('dashboard'))->assertSee($link, false);
    $this->actingAs(invoiceUser(null))->get(route('dashboard'))->assertDontSee($link, false);
});

test('the list ignores malformed filters', function () {
    Invoice::factory()->issued()->create(['number' => 'INV-ACM/2026/12/001', 'purchase_order_id' => $this->order->id]);

    $invoices = $this->actingAs(invoiceUser())->get(route('invoices.index', [
        'search' => ['x'], 'po_number' => ['x'], 'purchase_order_id' => ['1'], 'status' => ['x'], 'overdue' => ['1'], 'customer_id' => ['1'], 'date_from' => ['x'],
    ]))->assertOk()->viewData('invoices');

    expect($invoices)->toHaveCount(1);
});

test('the list can be filtered by status', function () {
    Invoice::factory()->issued()->create(['number' => 'INV-ACM/2026/12/001', 'purchase_order_id' => $this->order->id]);
    Invoice::factory()->voided()->create(['number' => 'INV-ACM/2026/12/002', 'purchase_order_id' => $this->order->id]);

    $invoices = $this->actingAs(invoiceUser())->get(route('invoices.index', ['status' => InvoiceDocumentStatus::Voided->value]))->viewData('invoices');

    expect($invoices->pluck('number')->all())->toBe(['INV-ACM/2026/12/002']);
});

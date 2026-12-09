<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Models\Payment;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Models\Quotation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * Void is guarded by the module's "approve" permission (prd-review decision #10). A user who may read, create, update
 * and delete the module but lacks approve is refused; with approve, a blank reason is a validation error and a real
 * reason voids the document.
 */
test('H2 voiding every document type needs the approve permission of its module and a reason', function (string $module, string $route, Closure $document) {
    $user = User::factory()->create();

    foreach (['read', 'create', 'update', 'delete', 'print'] as $action) {
        app(SetUserPermissionOverride::class)->handle($user, "{$module}.{$action}", OverrideEffect::Grant);
    }

    $model = $document();
    $this->actingAs($user)->post(route($route, $model), ['void_reason' => 'Because'])->assertForbidden();
    expect($model->fresh()->status->value)->not->toBe('voided');

    app(SetUserPermissionOverride::class)->handle($user, "{$module}.approve", OverrideEffect::Grant);

    $this->post(route($route, $model), ['void_reason' => ''])->assertSessionHasErrors('void_reason');
    expect($model->fresh()->status->value)->not->toBe('voided');

    $this->post(route($route, $model), ['void_reason' => 'Because'])->assertSessionHas('success');
    expect($model->fresh())->status->value->toBe('voided')->void_reason->toBe('Because');
})->with([
    'quotation' => ['quotation', 'quotations.void', fn () => Quotation::factory()->sent()->create()],
    'purchase order' => ['purchase_order', 'purchase-orders.void', fn () => PurchaseOrder::factory()->issued()->create()],
    'delivery note' => ['delivery', 'delivery-notes.void', fn () => DeliveryNote::factory()->issued()->create()],
    'invoice' => ['invoice', 'invoices.void', fn () => Invoice::factory()->issued()->create()],
    'payment' => ['payment', 'payments.void', fn () => Payment::factory()->verified()->create()],
]);

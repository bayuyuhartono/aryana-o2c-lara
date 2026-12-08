<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Actions\DeleteCustomer;
use App\Domains\Customer\Models\Customer;
use App\Domains\Shared\Exceptions\RecordInUse;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);

    $this->sales = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    $this->superAdmin = User::factory()->create()->assignRole(DefaultRole::SuperAdmin->value);
    $this->payload = [
        'code' => 'cust-001',
        'company_name' => 'PT Maju Jaya',
        'npwp' => '01.234.567.8-901.234',
        'pic_name' => 'Rudi',
        'pic_phone' => '08123456789',
        'pic_email' => 'rudi@example.com',
        'shipping_address' => 'Jalan Industri 1',
        'billing_address' => 'Jalan Keuangan 2',
    ];
});

test('customer pages and actions follow the customer.* permissions per role', function (DefaultRole $role, bool $reads, bool $creates, bool $updates, bool $deletes) {
    $user = User::factory()->create()->assignRole($role->value);
    $customer = Customer::factory()->create();
    $status = fn (bool $allowed): int => $allowed ? 200 : 403;

    $this->actingAs($user);

    $this->get(route('customers.index'))->assertStatus($status($reads));
    $this->get(route('customers.show', $customer))->assertStatus($status($reads));
    $this->get(route('customers.create'))->assertStatus($status($creates));
    $this->get(route('customers.edit', $customer))->assertStatus($status($updates));
    $this->post(route('customers.store'), $this->payload)->assertStatus($creates ? 302 : 403);
    $this->put(route('customers.update', $customer), [...$this->payload, 'code' => 'CUST-002'])->assertStatus($updates ? 302 : 403);
    $this->patch(route('customers.deactivate', $customer))->assertStatus($updates ? 302 : 403);
    $this->delete(route('customers.destroy', $customer))->assertStatus($deletes ? 302 : 403);
})->with([
    'super admin' => [DefaultRole::SuperAdmin, true, true, true, true],
    'sales' => [DefaultRole::Sales, true, true, true, false],
    'ppic' => [DefaultRole::Ppic, true, false, false, false],
    'finance' => [DefaultRole::Finance, true, false, false, false],
    'management' => [DefaultRole::Management, true, false, false, false],
]);

test('stores a customer with an upper-case code and digits-only NPWP', function () {
    $response = $this->actingAs($this->sales)->post(route('customers.store'), $this->payload);

    $customer = Customer::query()->sole();

    $response->assertRedirect(route('customers.show', $customer))
        ->assertSessionHas('success', 'Klien PT Maju Jaya berhasil dibuat.');
    expect($customer->code)->toBe('CUST-001')
        ->and($customer->npwp)->toBe('012345678901234')
        ->and($customer->billing_address)->toBe('Jalan Keuangan 2');

    $this->get(route('customers.show', $customer))->assertSee('01.234.567.8-901.234');
});

test('copies the shipping address when billing is the same', function () {
    $this->actingAs($this->sales)->post(route('customers.store'), [
        ...$this->payload,
        'billing_address' => '',
        'billing_same_as_shipping' => '1',
    ])->assertSessionHasNoErrors();

    expect(Customer::query()->sole()->billing_address)->toBe('Jalan Industri 1');
});

test('validates the customer input', function (array $overrides, string $field) {
    Customer::factory()->create(['code' => 'TAKEN-01']);

    $this->actingAs($this->sales)
        ->post(route('customers.store'), [...$this->payload, ...$overrides])
        ->assertSessionHasErrors($field);

    expect(Customer::query()->count())->toBe(1);
})->with([
    'missing code' => [['code' => ''], 'code'],
    'duplicate code in another case' => [['code' => 'taken-01'], 'code'],
    'missing company name' => [['company_name' => ''], 'company_name'],
    'short NPWP' => [['npwp' => '123'], 'npwp'],
    'NPWP with letters' => [['npwp' => 'abcdefghijklmno'], 'npwp'],
    'invalid PIC email' => [['pic_email' => 'nope'], 'pic_email'],
    'missing shipping address' => [['shipping_address' => ''], 'shipping_address'],
    'missing billing address' => [['billing_address' => ''], 'billing_address'],
]);

test('updates a customer while keeping its own code', function () {
    $customer = Customer::factory()->create(['code' => 'CUST-001']);

    $this->actingAs($this->sales)
        ->put(route('customers.update', $customer), [...$this->payload, 'company_name' => 'PT Baru'])
        ->assertRedirect(route('customers.show', $customer));

    expect($customer->fresh()->company_name)->toBe('PT Baru');
});

test('searches by code or company name and filters by status', function () {
    Customer::factory()->create(['code' => 'AAA-1', 'company_name' => 'PT Alpha']);
    Customer::factory()->inactive()->create(['code' => 'BBB-1', 'company_name' => 'PT Beta']);

    $this->actingAs($this->sales);

    $this->get(route('customers.index', ['search' => 'alpha']))->assertSee('PT Alpha')->assertDontSee('PT Beta');
    $this->get(route('customers.index', ['search' => 'bbb']))->assertSee('PT Beta')->assertDontSee('PT Alpha');
    $this->get(route('customers.index', ['status' => 'inactive']))->assertSee('PT Beta')->assertDontSee('PT Alpha');
    $this->get(route('customers.index', ['status' => 'active']))->assertSee('PT Alpha')->assertDontSee('PT Beta');
});

test('toggles the active status', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($this->sales);

    $this->patch(route('customers.deactivate', $customer))->assertSessionHas('success');
    expect($customer->fresh()->is_active)->toBeFalse();

    $this->patch(route('customers.activate', $customer));
    expect($customer->fresh()->is_active)->toBeTrue();
});

test('deletes an unused customer', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($this->superAdmin)
        ->delete(route('customers.destroy', $customer))
        ->assertRedirect(route('customers.index'));

    expect(Customer::query()->count())->toBe(0);
});

test('shows a flash error when the customer is still in use', function () {
    $customer = Customer::factory()->create();
    $this->mock(DeleteCustomer::class)->shouldReceive('handle')->andThrow(RecordInUse::make());

    $this->actingAs($this->superAdmin)
        ->from(route('customers.show', $customer))
        ->delete(route('customers.destroy', $customer))
        ->assertRedirect(route('customers.show', $customer))
        ->assertSessionHas('error', 'Data masih dipakai di dokumen lain, nonaktifkan saja.');
});

test('action buttons follow the permissions', function () {
    $finance = User::factory()->create()->assignRole(DefaultRole::Finance->value);
    $customer = Customer::factory()->create();

    $this->actingAs($finance)
        ->get(route('customers.index'))
        ->assertDontSee(route('customers.create'))
        ->assertDontSee(route('customers.edit', $customer))
        ->assertDontSee(route('customers.deactivate', $customer))
        ->assertDontSee('delete-customers-'.$customer->id);
});

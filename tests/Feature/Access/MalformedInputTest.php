<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Models\Role;
use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->superAdmin = User::factory()->create()->assignRole(DefaultRole::SuperAdmin->value);
    $this->user = User::factory()->create()->assignRole(DefaultRole::Sales->value);
});

test('malformed permission overrides are rejected without changing anything', function (mixed $overrides) {
    $this->actingAs($this->superAdmin)
        ->putJson(route('users.permissions.update', $this->user), ['overrides' => $overrides])
        ->assertUnprocessable();

    $this->from(route('users.permissions.edit', $this->user))
        ->followingRedirects()
        ->put(route('users.permissions.update', $this->user), ['overrides' => $overrides])
        ->assertOk();

    expect($this->user->permissionOverrides()->exists())->toBeFalse();
})->with([
    'array value' => [['invoice' => ['create' => ['grant']]]],
    'integer value' => [['invoice' => ['create' => 1]]],
    'module is a string' => [['invoice' => 'grant']],
    'overrides is a string' => ['grant'],
    'mixed valid and broken values' => [['invoice' => ['read' => 'grant', 'create' => [['grant']]]]],
]);

test('malformed role permissions are rejected without changing anything', function (mixed $permissions) {
    $role = Role::findByName(DefaultRole::Sales->value);
    $before = $role->permissions()->pluck('name')->all();

    $this->actingAs($this->superAdmin)
        ->putJson(route('roles.permissions.update', $role), ['permissions' => $permissions])
        ->assertUnprocessable();

    $this->from(route('roles.permissions.edit', $role))
        ->followingRedirects()
        ->put(route('roles.permissions.update', $role), ['permissions' => $permissions])
        ->assertOk();

    expect($role->permissions()->pluck('name')->all())->toBe($before);
})->with([
    'nested array' => [[['customer.read']]],
    'integer' => [[5]],
    'string instead of a list' => ['customer.read'],
]);

test('array values in text fields are rejected, not crashed on', function (string $routeName, string $field) {
    $customer = Customer::factory()->create();
    $product = Product::factory()->create();
    [$method, $url, $form] = match ($routeName) {
        'login' => ['post', route('login.store'), route('login')],
        'users' => ['post', route('users.store'), route('users.create')],
        'user update' => ['put', route('users.update', $this->user), route('users.edit', $this->user)],
        'customers' => ['put', route('customers.update', $customer), route('customers.edit', $customer)],
        'products' => ['put', route('products.update', $product), route('products.edit', $product)],
    };

    if ($routeName !== 'login') {
        $this->actingAs($this->superAdmin);
    }

    $this->{$method.'Json'}($url, [$field => ['broken']])->assertUnprocessable();

    $this->from($form)->followingRedirects()->{$method}($url, [$field => ['broken']])->assertOk();
})->with([
    ['login', 'email'],
    ['login', 'password'],
    ['users', 'name'],
    ['users', 'email'],
    ['users', 'role_id'],
    ['user update', 'email'],
    ['customers', 'code'],
    ['customers', 'npwp'],
    ['customers', 'shipping_address'],
    ['customers', 'billing_address'],
    ['products', 'code'],
    ['products', 'standard_price'],
    ['products', 'specification'],
]);

test('malformed BOM rows are rejected, not crashed on', function (mixed $items) {
    $product = Product::factory()->create();
    $payload = ['code' => 'TRL-X', 'name' => 'X', 'standard_price' => 1, 'items' => $items];

    $this->actingAs($this->superAdmin)
        ->putJson(route('products.update', $product), $payload)
        ->assertUnprocessable();

    $this->from(route('products.edit', $product))
        ->followingRedirects()
        ->put(route('products.update', $product), $payload)
        ->assertOk();

    expect($product->bomItems()->exists())->toBeFalse();
})->with([
    'items is a string' => ['broken'],
    'row is a string' => [['broken']],
    'array material' => [[['material_id' => ['1'], 'quantity' => '1']]],
    'array quantity' => [[['material_id' => 1, 'quantity' => ['1']]]],
    'array notes' => [[['material_id' => 1, 'quantity' => '1', 'notes' => ['x']]]],
]);

test('array query parameters on list pages are ignored', function (string $routeName) {
    $this->actingAs($this->superAdmin)
        ->get(route($routeName, ['search' => ['x'], 'status' => ['y']]))
        ->assertOk();
})->with(['users.index', 'customers.index', 'products.index']);

<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function userWithRole(DefaultRole $role, bool $isActive = true): User
{
    $user = User::factory()->create(['is_active' => $isActive]);
    $user->assignRole($role->value);

    return $user;
}

/**
 * @param  array<string, list<string>>  $actionsByModule
 * @return list<string>
 */
function permissionNames(array $actionsByModule): array
{
    $names = [];

    foreach ($actionsByModule as $module => $actions) {
        foreach ($actions as $action) {
            $names[] = $action === 'sync_master' ? 'material.sync_master' : "{$module}.{$action}";
        }
    }

    return $names;
}

test('default role permissions match the contract and other permissions are rejected', function (DefaultRole $role, array $expectedPermissions) {
    $user = userWithRole($role);

    foreach (PermissionRegistry::all() as $permission) {
        expect($user->can($permission))->toBe(in_array($permission, $expectedPermissions, true), "{$role->value} → {$permission}");
    }
})->with([
    'sales' => [DefaultRole::Sales, permissionNames([
        'quotation' => ['create', 'read', 'update', 'delete', 'approve', 'print'],
        'purchase_order' => ['create', 'read', 'update', 'delete', 'approve', 'print'],
        'customer' => ['create', 'read', 'update'],
        'product' => ['read'],
        'delivery' => ['read'],
        'invoice' => ['read'],
        'payment' => ['read'],
        'dashboard' => ['read'],
        'report' => ['read'],
    ])],
    'ppic' => [DefaultRole::Ppic, permissionNames([
        'product' => ['create', 'read', 'update', 'delete'],
        'material' => ['create', 'read', 'update', 'delete', 'sync_master'],
        'purchase_order' => ['read', 'update'],
        'delivery' => ['create', 'read', 'update', 'delete', 'approve', 'print'],
        'customer' => ['read'],
        'quotation' => ['read'],
        'dashboard' => ['read'],
        'report' => ['read'],
    ])],
    'finance' => [DefaultRole::Finance, permissionNames([
        'invoice' => ['create', 'read', 'update', 'delete', 'approve', 'print'],
        'payment' => ['create', 'read', 'update', 'delete', 'approve', 'print'],
        'delivery' => ['read'],
        'purchase_order' => ['read'],
        'customer' => ['read'],
        'quotation' => ['read'],
        'product' => ['read'],
        'material' => ['read'],
        'setting' => ['read', 'update'],
        'dashboard' => ['read'],
        'report' => ['read', 'print'],
    ])],
    'management' => [DefaultRole::Management, permissionNames([
        'user' => ['read'], 'role' => ['read'], 'customer' => ['read'], 'material' => ['read'],
        'product' => ['read'], 'quotation' => ['read'], 'purchase_order' => ['read'], 'delivery' => ['read'],
        'invoice' => ['read'], 'payment' => ['read'], 'report' => ['read', 'print'], 'dashboard' => ['read'],
        'setting' => ['read'],
    ])],
    'super admin' => [DefaultRole::SuperAdmin, PermissionRegistry::all()],
]);

test('a revoke override beats the role permission', function () {
    $sales = userWithRole(DefaultRole::Sales);

    app(SetUserPermissionOverride::class)->handle($sales, 'customer.create', OverrideEffect::Revoke);

    expect($sales->can('customer.create'))->toBeFalse()
        ->and($sales->can('customer.read'))->toBeTrue();
});

test('a grant override adds a permission outside the role', function () {
    $sales = userWithRole(DefaultRole::Sales);

    app(SetUserPermissionOverride::class)->handle($sales, 'customer.delete', OverrideEffect::Grant);

    expect($sales->can('customer.delete'))->toBeTrue();
});

test('a null override returns the permission to the role', function () {
    $sales = userWithRole(DefaultRole::Sales);
    $setUserPermissionOverride = app(SetUserPermissionOverride::class);
    $setUserPermissionOverride->handle($sales, 'customer.create', OverrideEffect::Revoke);
    $setUserPermissionOverride->handle($sales, 'customer.delete', OverrideEffect::Grant);

    $setUserPermissionOverride->handle($sales, 'customer.create', null);
    $setUserPermissionOverride->handle($sales, 'customer.delete', null);

    expect($sales->can('customer.create'))->toBeTrue()
        ->and($sales->can('customer.delete'))->toBeFalse()
        ->and($sales->permissionOverrides()->count())->toBe(0);
});

test('overrides also apply to a user reloaded from the database', function () {
    $sales = userWithRole(DefaultRole::Sales);
    app(SetUserPermissionOverride::class)->handle($sales, 'quotation.delete', OverrideEffect::Revoke);

    expect(Gate::forUser($sales->fresh())->allows('quotation.delete'))->toBeFalse();
});

test('inactive users are denied all permissions, including granted overrides and Super Admin access', function (DefaultRole $role) {
    $user = userWithRole($role, isActive: false);
    app(SetUserPermissionOverride::class)->handle($user, 'customer.delete', OverrideEffect::Grant);

    expect($user->can('customer.delete'))->toBeFalse()
        ->and($user->can('dashboard.read'))->toBeFalse();
})->with([DefaultRole::Sales, DefaultRole::SuperAdmin]);

test('source explains where the effective permission comes from', function () {
    $resolver = app(PermissionResolver::class);
    $sales = userWithRole(DefaultRole::Sales);
    $setUserPermissionOverride = app(SetUserPermissionOverride::class);
    $setUserPermissionOverride->handle($sales, 'customer.create', OverrideEffect::Revoke);
    $setUserPermissionOverride->handle($sales, 'customer.delete', OverrideEffect::Grant);

    expect($resolver->source($sales, 'customer.create'))->toBe('revoke')
        ->and($resolver->source($sales, 'customer.delete'))->toBe('grant')
        ->and($resolver->source($sales, 'customer.read'))->toBe('role')
        ->and($resolver->source($sales, 'setting.update'))->toBe('none')
        ->and($resolver->source(userWithRole(DefaultRole::SuperAdmin), 'setting.update'))->toBe('super_admin')
        ->and($resolver->source(userWithRole(DefaultRole::SuperAdmin, isActive: false), 'setting.update'))->toBe('inactive');
});

test('revoking a role permission is respected by the resolver', function () {
    $finance = userWithRole(DefaultRole::Finance);
    app(SetUserPermissionOverride::class)->handle($finance, 'invoice.approve', OverrideEffect::Revoke);

    expect(app(PermissionResolver::class)->allows($finance, 'invoice.approve'))->toBeFalse();
});

test('non-permission abilities defer to policies or gates, except for active Super Admins and inactive users', function () {
    Gate::define('custom-ability', fn (User $user): bool => $user->email === 'allowed@acm.test');
    $allowedSales = userWithRole(DefaultRole::Sales);
    $allowedSales->forceFill(['email' => 'allowed@acm.test'])->save();
    $otherSales = userWithRole(DefaultRole::Sales);

    expect(Gate::forUser($allowedSales)->allows('custom-ability'))->toBeTrue()
        ->and(Gate::forUser($otherSales)->allows('custom-ability'))->toBeFalse()
        ->and(Gate::forUser(userWithRole(DefaultRole::SuperAdmin))->allows('custom-ability'))->toBeTrue();

    $allowedSales->forceFill(['is_active' => false])->save();

    expect(Gate::forUser($allowedSales)->allows('custom-ability'))->toBeFalse();
});

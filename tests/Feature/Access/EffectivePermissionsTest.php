<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->resolver = app(PermissionResolver::class);
});

test('lists role permissions with grants added and revokes removed', function () {
    $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    app(SetUserPermissionOverride::class)->handle($user, 'invoice.create', OverrideEffect::Grant);
    app(SetUserPermissionOverride::class)->handle($user, 'quotation.delete', OverrideEffect::Revoke);

    $permissions = $this->resolver->effectivePermissions($user->fresh());

    expect($permissions)
        ->toContain('invoice.create', 'quotation.create')
        ->not->toContain('quotation.delete', 'user.read');

    foreach ($permissions as $permission) {
        expect($this->resolver->allows($user->fresh(), $permission))->toBeTrue();
    }
});

test('a super admin holds every permission', function () {
    $superAdmin = User::factory()->create()->assignRole(DefaultRole::SuperAdmin->value);

    expect($this->resolver->effectivePermissions($superAdmin))->toBe(PermissionRegistry::all());
});

test('an inactive user holds nothing', function () {
    $user = User::factory()->inactive()->create()->assignRole(DefaultRole::Finance->value);

    expect($this->resolver->effectivePermissions($user))->toBe([]);
});

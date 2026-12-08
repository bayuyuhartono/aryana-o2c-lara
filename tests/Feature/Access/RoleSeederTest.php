<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

test('the seeder creates all permissions and five roles with display names', function () {
    $this->seed(RoleSeeder::class);

    expect(Permission::query()->pluck('name')->sort()->values()->all())->toBe(collect(PermissionRegistry::all())->sort()->values()->all())
        ->and(Role::query()->pluck('display_name', 'name')->all())->toEqualCanonicalizing([
            'super-admin' => 'Super Admin / IT',
            'sales' => 'Sales / Sales Admin',
            'ppic' => 'Production / PPIC & Warehouse',
            'finance' => 'Finance / Accounting',
            'management' => 'Management / Director',
        ]);
});

test('the seeder is idempotent and does not overwrite role permissions changed through the UI', function () {
    $this->seed(RoleSeeder::class);
    $sales = Role::findByName(DefaultRole::Sales->value);
    $sales->syncPermissions(['dashboard.read']);

    $this->seed(RoleSeeder::class);

    expect(Permission::query()->count())->toBe(count(PermissionRegistry::all()))
        ->and(Role::query()->count())->toBe(5)
        ->and($sales->fresh()->permissions->pluck('name')->all())->toBe(['dashboard.read']);
});

test('db:seed assigns the super-admin role to the Super Admin account and is safe to rerun', function () {
    $this->seed();
    $this->seed();

    $superAdmin = User::query()->where('email', config('app.super_admin.email'))->sole();

    expect($superAdmin->getRoleNames()->all())->toBe(['super-admin'])
        ->and($superAdmin->can('setting.update'))->toBeTrue()
        ->and(User::query()->count())->toBe(1);
});

<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);

    $this->superAdmin = User::factory()->create()->assignRole(DefaultRole::SuperAdmin->value);
    $this->salesRole = Role::findByName(DefaultRole::Sales->value);
});

test('role pages follow role.read and role.update per default role', function (string $role, int $indexStatus, int $matrixStatus, int $saveStatus) {
    $actor = User::factory()->create()->assignRole($role);
    $permissionsBefore = $this->salesRole->permissions()->pluck('name')->sort()->values()->all();

    $this->actingAs($actor);

    $this->get(route('roles.index'))->assertStatus($indexStatus);
    $this->get(route('roles.permissions.edit', $this->salesRole))->assertStatus($matrixStatus);

    $response = $this->put(route('roles.permissions.update', $this->salesRole), ['permissions' => ['customer.read']]);

    if ($saveStatus === 403) {
        $response->assertForbidden();
        expect($this->salesRole->permissions()->pluck('name')->sort()->values()->all())->toBe($permissionsBefore);
    } else {
        $response->assertRedirect(route('roles.permissions.edit', $this->salesRole));
    }
})->with([
    'super admin' => [DefaultRole::SuperAdmin->value, 200, 200, 302],
    'management (read only)' => [DefaultRole::Management->value, 200, 200, 403],
    'sales' => [DefaultRole::Sales->value, 403, 403, 403],
    'ppic' => [DefaultRole::Ppic->value, 403, 403, 403],
    'finance' => [DefaultRole::Finance->value, 403, 403, 403],
]);

test('the index lists every role with its display name and user count', function () {
    User::factory()->count(2)->create()->each->assignRole(DefaultRole::Sales->value);

    $response = $this->actingAs($this->superAdmin)->get(route('roles.index'))->assertOk();

    foreach (DefaultRole::cases() as $role) {
        $response->assertSee($role->label());
    }
});

test('the matrix shows every module × action plus material.sync_master, checked per role', function () {
    $response = $this->actingAs($this->superAdmin)
        ->get(route('roles.permissions.edit', $this->salesRole))
        ->assertOk()
        ->assertSee('Simpan hak role');

    foreach (PermissionRegistry::all() as $permission) {
        $response->assertSee('value="'.$permission.'"', escape: false);
    }

    $content = $response->getContent();

    expect($content)->toMatch('/value="quotation\.create"[^>]*checked/')
        ->and($content)->not->toMatch('/value="material\.sync_master"[^>]*checked/');
});

test('saving the matrix replaces the role permissions', function () {
    $this->actingAs($this->superAdmin)
        ->put(route('roles.permissions.update', $this->salesRole), [
            'permissions' => ['customer.read', 'customer.create', PermissionRegistry::MATERIAL_SYNC_MASTER],
        ])
        ->assertRedirect(route('roles.permissions.edit', $this->salesRole))
        ->assertSessionHas('success');

    expect($this->salesRole->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['customer.create', 'customer.read', 'material.sync_master']);
});

test('saving the matrix changes what users of that role can do', function () {
    $salesUser = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    expect($salesUser->can('quotation.create'))->toBeTrue();

    $this->actingAs($this->superAdmin)
        ->put(route('roles.permissions.update', $this->salesRole), ['permissions' => ['customer.read']]);

    $salesUser = User::query()->find($salesUser->id);

    expect($salesUser->can('quotation.create'))->toBeFalse()
        ->and($salesUser->can('customer.read'))->toBeTrue();
});

test('unchecking everything leaves the role without permissions', function () {
    $this->actingAs($this->superAdmin)
        ->put(route('roles.permissions.update', $this->salesRole), [])
        ->assertSessionHasNoErrors();

    expect($this->salesRole->fresh()->permissions)->toBeEmpty();
});

test('rejects unknown permission names', function () {
    $permissionsBefore = $this->salesRole->permissions()->pluck('name')->sort()->values()->all();

    $this->actingAs($this->superAdmin)
        ->put(route('roles.permissions.update', $this->salesRole), ['permissions' => ['customer.read', 'nuclear.launch']])
        ->assertSessionHasErrors('permissions.1');

    expect($this->salesRole->permissions()->pluck('name')->sort()->values()->all())->toBe($permissionsBefore);
});

test('management sees the matrix read-only', function () {
    $management = User::factory()->create()->assignRole(DefaultRole::Management->value);

    $this->actingAs($management)
        ->get(route('roles.permissions.edit', $this->salesRole))
        ->assertOk()
        ->assertSee('<fieldset disabled', escape: false)
        ->assertDontSee('Simpan hak role');
});

test('the super-admin matrix is read-only, even for a super admin', function () {
    $superAdminRole = Role::findByName(DefaultRole::SuperAdmin->value);

    $this->actingAs($this->superAdmin);

    $this->get(route('roles.permissions.edit', $superAdminRole))
        ->assertOk()
        ->assertSee('Super Admin selalu punya semua hak')
        ->assertDontSee('Simpan hak role');

    $this->put(route('roles.permissions.update', $superAdminRole), ['permissions' => ['customer.read']])
        ->assertForbidden();
});

describe('a non super admin cannot hand out permissions they do not hold', function () {
    beforeEach(function () {
        $this->roleEditor = User::factory()->create()->assignRole(DefaultRole::Management->value);
        app(SetUserPermissionOverride::class)->handle($this->roleEditor, 'role.update', OverrideEffect::Grant);
    });

    test('cannot edit the matrix of a role they hold', function () {
        $managementRole = Role::findByName(DefaultRole::Management->value);

        $this->actingAs($this->roleEditor);

        $this->get(route('roles.permissions.edit', $managementRole))
            ->assertOk()
            ->assertSee('Anda tidak bisa mengubah hak role yang Anda pegang sendiri.')
            ->assertDontSee('Simpan hak role');

        $this->put(route('roles.permissions.update', $managementRole), ['permissions' => PermissionRegistry::all()])
            ->assertForbidden();

        expect($managementRole->permissions()->where('name', 'user.update')->exists())->toBeFalse();
    });

    test('adding a permission they do not hold is rejected by name', function () {
        $currentPermissions = $this->salesRole->permissions()->pluck('name')->all();

        $this->actingAs($this->roleEditor)
            ->put(route('roles.permissions.update', $this->salesRole), ['permissions' => [...$currentPermissions, 'invoice.create']])
            ->assertSessionHasErrors(['permissions.'.count($currentPermissions) => 'Anda tidak memiliki hak "Invoice: Tambah" (invoice.create), sehingga tidak bisa menambahkannya ke role.']);

        expect($this->salesRole->permissions()->where('name', 'invoice.create')->exists())->toBeFalse();
    });

    test('adding a permission they hold and removing any permission are allowed', function () {
        $currentPermissions = $this->salesRole->permissions()->pluck('name')->all();

        $this->actingAs($this->roleEditor)
            ->put(route('roles.permissions.update', $this->salesRole), [
                'permissions' => [...array_diff($currentPermissions, ['quotation.delete']), 'setting.read'],
            ])
            ->assertSessionHasNoErrors();

        expect($this->salesRole->permissions()->pluck('name'))
            ->toContain('setting.read')
            ->not->toContain('quotation.delete');
    });

    test('checkboxes for permissions they do not hold are disabled unless already granted', function () {
        $content = $this->actingAs($this->roleEditor)
            ->get(route('roles.permissions.edit', $this->salesRole))
            ->assertOk()
            ->getContent();

        expect($content)
            ->toMatch('/data-tip="Anda tidak memiliki hak ini">\s*<input[^>]*value="invoice\.create"[^>]*disabled/s')
            ->not->toMatch('/value="quotation\.delete"[^>]*disabled/s')
            ->not->toMatch('/value="setting\.read"[^>]*disabled/s');
    });
});

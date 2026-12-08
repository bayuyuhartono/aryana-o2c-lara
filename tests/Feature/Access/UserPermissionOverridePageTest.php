<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Support\PermissionRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);

    $this->superAdmin = User::factory()->create()->assignRole(DefaultRole::SuperAdmin->value);
    $this->salesUser = User::factory()->create(['name' => 'Sari Sales'])->assignRole(DefaultRole::Sales->value);

    /**
     * All permissions default to "inherit", then are overridden according to $changes ([module => [action => choice]]).
     *
     * @param  array<string, array<string, string>>  $changes
     * @return array{overrides: array<string, array<string, string>>}
     */
    $this->overridePayload = function (array $changes = []): array {
        $overrides = [];

        foreach (PermissionRegistry::all() as $permission) {
            [$module, $action] = explode('.', $permission, 2);
            $overrides[$module][$action] = $changes[$module][$action] ?? 'inherit';
        }

        return ['overrides' => $overrides];
    };
});

test('shows a choice and the effective right with its source for every permission', function () {
    app(SetUserPermissionOverride::class)->handle($this->salesUser, 'quotation.delete', OverrideEffect::Revoke);
    app(SetUserPermissionOverride::class)->handle($this->salesUser, 'invoice.create', OverrideEffect::Grant);

    $response = $this->actingAs($this->superAdmin)
        ->get(route('users.permissions.edit', $this->salesUser))
        ->assertOk()
        ->assertSee(DefaultRole::Sales->label())
        ->assertSee('Diizinkan (dari role)')
        ->assertSee('Ditolak (override)')
        ->assertSee('Diizinkan (override)')
        ->assertSee('Tidak ada hak');

    foreach (PermissionRegistry::all() as $permission) {
        [$module, $action] = explode('.', $permission, 2);
        $response->assertSee('name="overrides['.$module.']['.$action.']"', escape: false);
    }

    expect($response->getContent())
        ->toMatch('/name="overrides\[quotation\]\[delete\]".*?value="revoke"\s+selected/s')
        ->toMatch('/name="overrides\[invoice\]\[create\]".*?value="grant"\s+selected/s');
});

test('saves grant, revoke and inherit overrides', function () {
    app(SetUserPermissionOverride::class)->handle($this->salesUser, 'quotation.print', OverrideEffect::Revoke);

    $this->actingAs($this->superAdmin)
        ->put(route('users.permissions.update', $this->salesUser), ($this->overridePayload)([
            'invoice' => ['create' => 'grant'],
            'quotation' => ['delete' => 'revoke'],
            'material' => ['sync_master' => 'grant'],
        ]))
        ->assertRedirect(route('users.permissions.edit', $this->salesUser))
        ->assertSessionHas('success');

    $overrides = $this->salesUser->fresh()->permissionOverrides()->with('permission')->get()
        ->mapWithKeys(fn ($override) => [$override->permission->name => $override->effect])
        ->sortKeys()
        ->all();

    expect($overrides)->toBe([
        'invoice.create' => OverrideEffect::Grant,
        'material.sync_master' => OverrideEffect::Grant,
        'quotation.delete' => OverrideEffect::Revoke,
    ]);
});

test('a grant override opens a page the role does not allow', function () {
    $this->actingAs($this->salesUser)->get(route('users.index'))->assertForbidden();

    $this->actingAs($this->superAdmin)
        ->put(route('users.permissions.update', $this->salesUser), ($this->overridePayload)(['user' => ['read' => 'grant']]));

    $this->actingAs(User::query()->find($this->salesUser->id))
        ->get(route('users.index'))
        ->assertOk();
});

test('a revoke override closes a page the role allows', function () {
    $management = User::factory()->create()->assignRole(DefaultRole::Management->value);
    $this->actingAs($management)->get(route('roles.index'))->assertOk();

    $this->actingAs($this->superAdmin)
        ->put(route('users.permissions.update', $management), ($this->overridePayload)(['role' => ['read' => 'revoke']]));

    $this->actingAs(User::query()->find($management->id))
        ->get(route('roles.index'))
        ->assertForbidden();
});

test('rejects invalid choices and unknown permissions', function (array $overrides, string $errorKey) {
    $this->actingAs($this->superAdmin)
        ->put(route('users.permissions.update', $this->salesUser), ['overrides' => $overrides])
        ->assertSessionHasErrors($errorKey);

    expect($this->salesUser->permissionOverrides()->exists())->toBeFalse();
})->with([
    'invalid choice' => [['customer' => ['read' => 'maybe']], 'overrides.customer.read'],
    'unknown permission' => [['nuclear' => ['launch' => 'grant']], 'overrides'],
    'missing overrides' => [[], 'overrides'],
]);

describe('a non super admin cannot grant what they do not hold', function () {
    beforeEach(function () {
        $this->manager = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        foreach (['user.read', 'user.update'] as $permission) {
            app(SetUserPermissionOverride::class)->handle($this->manager, $permission, OverrideEffect::Grant);
        }
    });

    test('granting a permission outside their own rights is rejected by name', function () {
        $this->actingAs($this->manager)
            ->put(route('users.permissions.update', $this->salesUser), ($this->overridePayload)(['invoice' => ['create' => 'grant']]))
            ->assertSessionHasErrors(['overrides.invoice.create' => 'Anda tidak memiliki hak "Invoice: Tambah" (invoice.create), sehingga tidak bisa mengizinkannya.']);

        expect($this->salesUser->permissionOverrides()->exists())->toBeFalse();
    });

    test('granting a permission they hold and revoking any permission are allowed', function () {
        $this->actingAs($this->manager)
            ->put(route('users.permissions.update', $this->salesUser), ($this->overridePayload)([
                'invoice' => ['read' => 'revoke'],
                'user' => ['read' => 'grant'],
            ]))
            ->assertSessionHasNoErrors();

        $salesUser = User::query()->find($this->salesUser->id);

        expect($salesUser->can('user.read'))->toBeTrue()
            ->and($salesUser->can('invoice.read'))->toBeFalse();
    });

    test('a grant that already exists can be kept', function () {
        app(SetUserPermissionOverride::class)->handle($this->salesUser, 'invoice.create', OverrideEffect::Grant);

        $this->actingAs($this->manager)
            ->put(route('users.permissions.update', $this->salesUser), ($this->overridePayload)(['invoice' => ['create' => 'grant']]))
            ->assertSessionHasNoErrors();
    });

    test('the grant option is disabled for permissions they do not hold', function () {
        $content = $this->actingAs($this->manager)
            ->get(route('users.permissions.edit', $this->salesUser))
            ->assertOk()
            ->getContent();

        preg_match('/name="overrides\[invoice\]\[create\]".*?<\/select>/s', $content, $notHeld);
        preg_match('/name="overrides\[user\]\[read\]".*?<\/select>/s', $content, $held);

        expect($notHeld[0])->toMatch('/value="grant"[^>]*disabled[^>]*title="Anda tidak memiliki hak ini"/s')
            ->and($held[0])->not->toContain('disabled');
    });
});

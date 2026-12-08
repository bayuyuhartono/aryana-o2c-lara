<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);

    $this->superAdmin = User::factory()->create(['name' => 'Main Admin'])->assignRole(DefaultRole::SuperAdmin->value);
    $this->salesRole = Role::findByName(DefaultRole::Sales->value);
    $this->superAdminRole = Role::findByName(DefaultRole::SuperAdmin->value);

    /**
     * Regular sales user granted user management permission through an override (not a Super Admin).
     */
    $this->makeUserManager = function (): User {
        $manager = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        foreach (['user.read', 'user.create', 'user.update'] as $permission) {
            app(SetUserPermissionOverride::class)->handle($manager, $permission, OverrideEffect::Grant);
        }

        return $manager;
    };
});

describe('page access per role', function () {
    test('user pages follow the user.* permissions of each default role', function (string $role, array $expectedStatuses) {
        $actor = User::factory()->create()->assignRole($role);
        $target = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        $this->actingAs($actor);

        $this->get(route('users.index'))->assertStatus($expectedStatuses['index']);
        $this->get(route('users.create'))->assertStatus($expectedStatuses['create']);
        $this->get(route('users.edit', $target))->assertStatus($expectedStatuses['edit']);
        $this->get(route('users.permissions.edit', $target))->assertStatus($expectedStatuses['permissions']);
    })->with([
        'super admin' => [DefaultRole::SuperAdmin->value, ['index' => 200, 'create' => 200, 'edit' => 200, 'permissions' => 200]],
        'management (read only)' => [DefaultRole::Management->value, ['index' => 200, 'create' => 403, 'edit' => 403, 'permissions' => 403]],
        'sales' => [DefaultRole::Sales->value, ['index' => 403, 'create' => 403, 'edit' => 403, 'permissions' => 403]],
        'ppic' => [DefaultRole::Ppic->value, ['index' => 403, 'create' => 403, 'edit' => 403, 'permissions' => 403]],
        'finance' => [DefaultRole::Finance->value, ['index' => 403, 'create' => 403, 'edit' => 403, 'permissions' => 403]],
    ]);

    test('user write routes reject roles without user.create or user.update', function () {
        $management = User::factory()->create()->assignRole(DefaultRole::Management->value);
        $target = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        $this->actingAs($management);

        $this->post(route('users.store'), [
            'name' => 'Newcomer', 'email' => 'new@acm.local', 'password' => 'Secret#2026', 'password_confirmation' => 'Secret#2026', 'role_id' => $this->salesRole->id,
        ])->assertForbidden();
        $this->put(route('users.update', $target), ['name' => 'Changed', 'email' => $target->email])->assertForbidden();
        $this->patch(route('users.deactivate', $target))->assertForbidden();

        expect(User::query()->where('email', 'new@acm.local')->exists())->toBeFalse()
            ->and($target->fresh()->name)->not->toBe('Changed')
            ->and($target->fresh()->is_active)->toBeTrue();
    });

    test('guest is redirected to login', function () {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    });
});

describe('index', function () {
    test('lists users with their role and status', function () {
        User::factory()->inactive()->create(['name' => 'Rina Dormant'])->assignRole(DefaultRole::Finance->value);

        $this->actingAs($this->superAdmin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Rina Dormant')
            ->assertSee(DefaultRole::Finance->label())
            ->assertSee('Nonaktif');
    });

    test('searches by name or email', function () {
        User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@acm.local']);
        User::factory()->create(['name' => 'Siti Aminah', 'email' => 'siti@acm.local']);

        $this->actingAs($this->superAdmin);

        $this->get(route('users.index', ['search' => 'budi']))
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');

        $this->get(route('users.index', ['search' => 'siti@acm']))
            ->assertSee('Siti Aminah')
            ->assertDontSee('Budi Santoso');
    });

    test('paginates 15 users per page and keeps the search in the links', function () {
        User::factory()->count(20)->sequence(fn ($sequence) => ['name' => sprintf('Staff %02d', $sequence->index + 1)])->create();

        $this->actingAs($this->superAdmin);

        $this->get(route('users.index', ['search' => 'Staff']))
            ->assertSee('Staff 15')
            ->assertDontSee('Staff 16')
            ->assertSee('search=Staff&amp;page=2', escape: false);

        $this->get(route('users.index', ['search' => 'Staff', 'page' => 2]))
            ->assertSee('Staff 16')
            ->assertDontSee('Staff 15');
    });
});

describe('create', function () {
    test('stores a user with a hashed password and the selected role', function () {
        $this->actingAs($this->superAdmin)
            ->post(route('users.store'), [
                'name' => 'Dewi Lestari',
                'email' => 'dewi@acm.local',
                'password' => 'Secret#2026',
                'password_confirmation' => 'Secret#2026',
                'role_id' => $this->salesRole->id,
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $user = User::query()->where('email', 'dewi@acm.local')->sole();

        expect($user->name)->toBe('Dewi Lestari')
            ->and(Hash::check('Secret#2026', $user->password))->toBeTrue()
            ->and($user->is_active)->toBeTrue()
            ->and($user->getRoleNames()->all())->toBe([DefaultRole::Sales->value]);
    });

    test('validates the input', function (array $overrides, string $field) {
        User::factory()->create(['email' => 'taken@acm.local']);

        $payload = array_merge([
            'name' => 'Dewi Lestari',
            'email' => 'dewi@acm.local',
            'password' => 'Secret#2026',
            'password_confirmation' => 'Secret#2026',
            'role_id' => fn () => $this->salesRole->id,
        ], $overrides);
        $payload = array_map(fn ($value) => $value instanceof Closure ? $value() : $value, $payload);

        $this->actingAs($this->superAdmin)
            ->post(route('users.store'), $payload)
            ->assertSessionHasErrors($field);

        expect(User::query()->where('name', 'Dewi Lestari')->exists())->toBeFalse();
    })->with([
        'missing name' => [['name' => ''], 'name'],
        'invalid email' => [['email' => 'not-an-email'], 'email'],
        'duplicate email' => [['email' => 'taken@acm.local'], 'email'],
        'missing password' => [['password' => '', 'password_confirmation' => ''], 'password'],
        'password confirmation mismatch' => [['password_confirmation' => 'Other#2026'], 'password'],
        'missing role' => [['role_id' => ''], 'role_id'],
        'unknown role' => [['role_id' => 999], 'role_id'],
    ]);
});

describe('edit', function () {
    test('updates name, email and role without touching the password when it is left empty', function () {
        $user = User::factory()->create(['email' => 'old@acm.local'])->assignRole(DefaultRole::Sales->value);
        $originalPasswordHash = $user->password;
        $financeRole = Role::findByName(DefaultRole::Finance->value);

        $this->actingAs($this->superAdmin)
            ->put(route('users.update', $user), [
                'name' => 'New Name',
                'email' => 'new@acm.local',
                'password' => '',
                'password_confirmation' => '',
                'role_id' => $financeRole->id,
            ])
            ->assertRedirect(route('users.index'));

        $user->refresh();

        expect($user->name)->toBe('New Name')
            ->and($user->email)->toBe('new@acm.local')
            ->and($user->password)->toBe($originalPasswordHash)
            ->and($user->getRoleNames()->all())->toBe([DefaultRole::Finance->value]);
    });

    test('changes the password when a new one is filled in', function () {
        $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        $this->actingAs($this->superAdmin)
            ->put(route('users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'password' => 'BrandNew#2026',
                'password_confirmation' => 'BrandNew#2026',
                'role_id' => $this->salesRole->id,
            ])
            ->assertSessionHasNoErrors();

        expect(Hash::check('BrandNew#2026', $user->fresh()->password))->toBeTrue();
    });

    test('keeps its own email but rejects an email that belongs to another user', function () {
        $user = User::factory()->create(['email' => 'me@acm.local'])->assignRole(DefaultRole::Sales->value);
        User::factory()->create(['email' => 'someone.else@acm.local']);

        $this->actingAs($this->superAdmin);

        $this->put(route('users.update', $user), ['name' => 'Me', 'email' => 'me@acm.local', 'role_id' => $this->salesRole->id])
            ->assertSessionHasNoErrors();

        $this->put(route('users.update', $user), ['name' => 'Me', 'email' => 'someone.else@acm.local', 'role_id' => $this->salesRole->id])
            ->assertSessionHasErrors('email');

        expect($user->fresh()->email)->toBe('me@acm.local');
    });

    test('shows an error instead of demoting the last active super admin', function () {
        $this->actingAs($this->superAdmin)
            ->from(route('users.edit', $this->superAdmin))
            ->put(route('users.update', $this->superAdmin), [
                'name' => $this->superAdmin->name,
                'email' => $this->superAdmin->email,
                'role_id' => $this->salesRole->id,
            ])
            ->assertRedirect(route('users.edit', $this->superAdmin))
            ->assertSessionHas('error', 'Super Admin aktif terakhir tidak bisa dinonaktifkan atau dicabut role-nya.');

        expect($this->superAdmin->fresh()->hasRole(DefaultRole::SuperAdmin->value))->toBeTrue();
    });
});

describe('activation', function () {
    test('deactivates and reactivates another user', function () {
        $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        $this->actingAs($this->superAdmin);

        $this->patch(route('users.deactivate', $user))->assertSessionHas('success');
        expect($user->fresh()->is_active)->toBeFalse();

        $this->patch(route('users.activate', $user))->assertSessionHas('success');
        expect($user->fresh()->is_active)->toBeTrue();
    });

    test('a super admin cannot deactivate themselves', function () {
        $this->actingAs($this->superAdmin)
            ->from(route('users.index'))
            ->patch(route('users.deactivate', $this->superAdmin))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');

        expect($this->superAdmin->fresh()->is_active)->toBeTrue();
    });

    test('the index offers the deactivate confirmation modal', function () {
        $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        $this->actingAs($this->superAdmin)
            ->get(route('users.index'))
            ->assertSee('<dialog id="deactivate-user-'.$user->id.'"', escape: false)
            ->assertSee('action="'.route('users.deactivate', $user).'"', escape: false);
    });

    test('there is no route to delete a user', function () {
        $user = User::factory()->create();

        $this->actingAs($this->superAdmin)
            ->delete('/users/'.$user->id)
            ->assertMethodNotAllowed();

        expect($user->fresh())->not->toBeNull();
    });
});

describe('privilege escalation is blocked for non super admins', function () {
    test('(a) cannot create a user with the super-admin role', function () {
        $manager = ($this->makeUserManager)();

        $this->actingAs($manager)
            ->post(route('users.store'), [
                'name' => 'Intruder', 'email' => 'intruder@acm.local',
                'password' => 'Secret#2026', 'password_confirmation' => 'Secret#2026',
                'role_id' => $this->superAdminRole->id,
            ])
            ->assertSessionHasErrors(['role_id' => 'Anda tidak bisa memberikan role "Super Admin / IT" karena role itu punya hak yang tidak Anda miliki.']);

        expect(User::query()->where('email', 'intruder@acm.local')->exists())->toBeFalse();
    });

    test('(a) cannot promote another user to super-admin', function () {
        $manager = ($this->makeUserManager)();
        $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);

        $this->actingAs($manager)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => $user->email, 'role_id' => $this->superAdminRole->id])
            ->assertSessionHasErrors('role_id');

        expect($user->fresh()->hasRole(DefaultRole::SuperAdmin->value))->toBeFalse();
    });

    test('(a) roles the manager cannot assign are disabled in the role select', function () {
        $manager = ($this->makeUserManager)();

        $content = $this->actingAs($manager)->get(route('users.create'))->assertOk()->getContent();

        expect($content)
            ->toMatch('/value="'.$this->superAdminRole->id.'"[^>]*disabled[^>]*title="Anda tidak memiliki hak ini"/s')
            ->not->toMatch('/value="'.$this->salesRole->id.'"[^>]*disabled/s');
    });

    test('(a) can assign a role whose permissions the manager holds', function () {
        $manager = ($this->makeUserManager)();
        $user = User::factory()->create()->assignRole(DefaultRole::Finance->value);
        $viewerRole = Role::create(['name' => 'customer-viewer', 'guard_name' => 'web', 'display_name' => 'Customer viewer']);
        $viewerRole->givePermissionTo('customer.read');

        $this->actingAs($manager)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => $user->email, 'role_id' => $viewerRole->id])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->getRoleNames()->all())->toBe(['customer-viewer']);
    });

    test('(a) cannot assign a role with broader permissions than their own', function () {
        $manager = ($this->makeUserManager)();
        $user = User::factory()->create()->assignRole(DefaultRole::Sales->value);
        $financeRole = Role::findByName(DefaultRole::Finance->value);

        $this->actingAs($manager)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => $user->email, 'role_id' => $financeRole->id])
            ->assertSessionHasErrors(['role_id' => 'Anda tidak bisa memberikan role "Finance / Accounting" karena role itu punya hak yang tidak Anda miliki.']);

        $this->post(route('users.store'), [
            'name' => 'New Finance', 'email' => 'new.finance@acm.local',
            'password' => 'Secret#2026', 'password_confirmation' => 'Secret#2026',
            'role_id' => $financeRole->id,
        ])->assertSessionHasErrors('role_id');

        expect($user->fresh()->getRoleNames()->all())->toBe([DefaultRole::Sales->value])
            ->and(User::query()->where('email', 'new.finance@acm.local')->exists())->toBeFalse();
    });

    test('(a) can keep a role the user already has even without the right to assign it', function () {
        $manager = ($this->makeUserManager)();
        $user = User::factory()->create()->assignRole(DefaultRole::Finance->value);
        $financeRole = Role::findByName(DefaultRole::Finance->value);

        $this->actingAs($manager)
            ->put(route('users.update', $user), ['name' => 'Renamed', 'email' => $user->email, 'role_id' => $financeRole->id])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->name)->toBe('Renamed');
    });

    test('(b) cannot change their own role', function () {
        $manager = ($this->makeUserManager)();
        $financeRole = Role::findByName(DefaultRole::Finance->value);

        $this->actingAs($manager)
            ->put(route('users.update', $manager), ['name' => $manager->name, 'email' => $manager->email, 'role_id' => $financeRole->id])
            ->assertForbidden();

        expect($manager->fresh()->getRoleNames()->all())->toBe([DefaultRole::Sales->value]);
    });

    test('(b) can still change their own name, email and password', function () {
        $manager = ($this->makeUserManager)();

        $this->actingAs($manager)
            ->put(route('users.update', $manager), [
                'name' => 'My New Name',
                'email' => 'saya.new@acm.local',
                'password' => 'BrandNew#2026',
                'password_confirmation' => 'BrandNew#2026',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));

        $manager->refresh();

        expect($manager->name)->toBe('My New Name')
            ->and($manager->email)->toBe('saya.new@acm.local')
            ->and(Hash::check('BrandNew#2026', $manager->password))->toBeTrue();
    });

    test('(b) the own edit form hides the role field', function () {
        $manager = ($this->makeUserManager)();

        $this->actingAs($manager)
            ->get(route('users.edit', $manager))
            ->assertOk()
            ->assertDontSee('name="role_id"', escape: false);
    });

    test('(b) cannot change their own permission overrides or status', function () {
        $manager = ($this->makeUserManager)();

        $this->actingAs($manager);

        $this->get(route('users.permissions.edit', $manager))->assertForbidden();
        $this->put(route('users.permissions.update', $manager), ['overrides' => ['role' => ['update' => 'grant']]])
            ->assertForbidden();
        $this->patch(route('users.deactivate', $manager))->assertForbidden();

        expect($manager->fresh()->can('role.update'))->toBeFalse()
            ->and($manager->fresh()->is_active)->toBeTrue();
    });

    test('(c) cannot touch a super admin account', function () {
        $manager = ($this->makeUserManager)();
        $originalName = $this->superAdmin->name;

        $this->actingAs($manager);

        $this->get(route('users.edit', $this->superAdmin))->assertForbidden();
        $this->put(route('users.update', $this->superAdmin), ['name' => 'Hacked', 'email' => $this->superAdmin->email])
            ->assertForbidden();
        $this->get(route('users.permissions.edit', $this->superAdmin))->assertForbidden();
        $this->put(route('users.permissions.update', $this->superAdmin), ['overrides' => ['user' => ['read' => 'revoke']]])
            ->assertForbidden();
        $this->patch(route('users.deactivate', $this->superAdmin))->assertForbidden();

        $this->superAdmin->refresh();

        expect($this->superAdmin->name)->toBe($originalName)
            ->and($this->superAdmin->is_active)->toBeTrue()
            ->and($this->superAdmin->permissionOverrides)->toBeEmpty();
    });
});

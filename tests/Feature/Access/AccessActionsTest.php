<?php

use App\Domains\Access\Actions\AssignUserRole;
use App\Domains\Access\Actions\SetUserActive;
use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Actions\SyncRolePermissions;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Domains\Access\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function roleNamed(DefaultRole $role): Role
{
    return Role::findByName($role->value);
}

function createUserWithRole(DefaultRole $role, bool $isActive = true): User
{
    $user = User::factory()->create(['is_active' => $isActive]);
    $user->assignRole($role->value);

    return $user;
}

test('changing role permissions is audited and takes effect immediately', function () {
    $superAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    $this->actingAs($superAdmin);
    $role = roleNamed(DefaultRole::Sales);

    app(SyncRolePermissions::class)->handle($role, ['dashboard.read', 'customer.read']);

    $activity = Activity::query()->inLog('audit')->forEvent('permissions_updated')->sole();
    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['customer.read', 'dashboard.read'])
        ->and($activity->subject->is($role))->toBeTrue()
        ->and($activity->causer->is($superAdmin))->toBeTrue()
        ->and($activity->attribute_changes['old']['permissions'])->toContain('quotation.create')
        ->and($activity->attribute_changes['attributes']['permissions'])->toBe(['customer.read', 'dashboard.read'])
        ->and(createUserWithRole(DefaultRole::Sales)->can('quotation.create'))->toBeFalse();
});

test('unknown permissions are rejected when setting role permissions', function () {
    app(SyncRolePermissions::class)->handle(roleNamed(DefaultRole::Sales), ['customer.export']);
})->throws(AccessRuleViolation::class);

test('override changes are recorded in the audit log with old and new values', function () {
    $sales = createUserWithRole(DefaultRole::Sales);
    $setUserPermissionOverride = app(SetUserPermissionOverride::class);

    $setUserPermissionOverride->handle($sales, 'customer.create', OverrideEffect::Revoke);
    $setUserPermissionOverride->handle($sales, 'customer.create', null);

    $changes = Activity::query()->inLog('audit')->forEvent('permission_override_updated')->oldest('id')->get()
        ->map(fn (Activity $activity): array => $activity->attribute_changes->all())
        ->all();

    expect($changes)->toEqual([
        ['old' => ['permission_overrides' => ['customer.create' => null]], 'attributes' => ['permission_overrides' => ['customer.create' => 'revoke']]],
        ['old' => ['permission_overrides' => ['customer.create' => 'revoke']], 'attributes' => ['permission_overrides' => ['customer.create' => null]]],
    ]);
});

test('unchanged overrides do not add an audit log entry', function () {
    $sales = createUserWithRole(DefaultRole::Sales);

    app(SetUserPermissionOverride::class)->handle($sales, 'customer.create', null);

    expect(Activity::query()->count())->toBe(0);
});

test('assigning a role replaces the previous one and is audited', function () {
    $user = createUserWithRole(DefaultRole::Sales);

    app(AssignUserRole::class)->handle($user, roleNamed(DefaultRole::Finance));

    $activity = Activity::query()->inLog('audit')->forEvent('role_updated')->sole();
    expect($user->fresh()->getRoleNames()->all())->toBe(['finance'])
        ->and($activity->attribute_changes->all())->toEqual(['old' => ['roles' => ['sales']], 'attributes' => ['roles' => ['finance']]]);
});

test('the last active Super Admin role cannot be revoked', function () {
    $superAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    createUserWithRole(DefaultRole::SuperAdmin, isActive: false);

    expect(fn () => app(AssignUserRole::class)->handle($superAdmin, roleNamed(DefaultRole::Sales)))
        ->toThrow(AccessRuleViolation::class, __('The last active Super Admin cannot be deactivated or lose the Super Admin role.'));

    expect($superAdmin->fresh()->hasRole('super-admin'))->toBeTrue();
});

test('the Super Admin role can be revoked if another active Super Admin remains', function () {
    $superAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    createUserWithRole(DefaultRole::SuperAdmin);

    app(AssignUserRole::class)->handle($superAdmin, roleNamed(DefaultRole::Sales));

    expect($superAdmin->fresh()->getRoleNames()->all())->toBe(['sales']);
});

test('user deactivation is recorded in the audit log with the acting user', function () {
    $superAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    $sales = createUserWithRole(DefaultRole::Sales);

    app(SetUserActive::class)->handle($sales, false, $superAdmin);

    $activity = Activity::query()->inLog('audit')->forEvent('deactivated')->sole();
    expect($sales->fresh()->is_active)->toBeFalse()
        ->and($activity->causer->is($superAdmin))->toBeTrue()
        ->and($activity->attribute_changes->all())->toEqual(['old' => ['is_active' => true], 'attributes' => ['is_active' => false]]);
});

test('users cannot deactivate themselves', function () {
    $superAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    createUserWithRole(DefaultRole::SuperAdmin);

    expect(fn () => app(SetUserActive::class)->handle($superAdmin, false, $superAdmin))
        ->toThrow(AccessRuleViolation::class, __('You cannot deactivate your own account.'));

    expect($superAdmin->fresh()->is_active)->toBeTrue();
});

test('the last active Super Admin cannot be deactivated', function () {
    $lastSuperAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    $actor = createUserWithRole(DefaultRole::Sales);

    expect(fn () => app(SetUserActive::class)->handle($lastSuperAdmin, false, $actor))
        ->toThrow(AccessRuleViolation::class);

    expect($lastSuperAdmin->fresh()->is_active)->toBeTrue();
});

test('inactive users can be reactivated', function () {
    $superAdmin = createUserWithRole(DefaultRole::SuperAdmin);
    $sales = createUserWithRole(DefaultRole::Sales, isActive: false);

    app(SetUserActive::class)->handle($sales, true, $superAdmin);

    expect($sales->fresh()->is_active)->toBeTrue()
        ->and($sales->fresh()->can('dashboard.read'))->toBeTrue();
});

test('H1 role assignment and permission override changes are audited with the acting user, the time and old and new values', function () {
    $admin = createUserWithRole(DefaultRole::SuperAdmin);
    $this->actingAs($admin);
    $user = createUserWithRole(DefaultRole::Sales);

    app(AssignUserRole::class)->handle($user, roleNamed(DefaultRole::Finance));
    app(SetUserPermissionOverride::class)->handle($user, 'customer.create', OverrideEffect::Revoke);

    expectAuditTrail(auditEntry($user, 'role_updated'), $admin, ['roles' => ['sales']], ['roles' => ['finance']]);
    expectAuditTrail(auditEntry($user, 'permission_override_updated'), $admin, ['permission_overrides' => ['customer.create' => null]], ['permission_overrides' => ['customer.create' => 'revoke']]);
});

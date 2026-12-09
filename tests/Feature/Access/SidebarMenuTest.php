<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
});

test('the settings menu follows user.read and role.read', function (string $role, bool $seesUsers, bool $seesRoles) {
    $user = User::factory()->create()->assignRole($role);

    $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $seesUsers
        ? $response->assertSee('href="'.route('users.index').'"', escape: false)
        : $response->assertDontSee('href="'.route('users.index').'"', escape: false);

    $seesRoles
        ? $response->assertSee('href="'.route('roles.index').'"', escape: false)
        : $response->assertDontSee('href="'.route('roles.index').'"', escape: false);

    ($seesUsers || $seesRoles)
        ? $response->assertSee('Pengaturan')
        : $response->assertDontSee('Pengaturan');
})->with([
    'super admin' => [DefaultRole::SuperAdmin->value, true, true],
    'management' => [DefaultRole::Management->value, true, true],
    'sales' => [DefaultRole::Sales->value, false, false],
    'ppic' => [DefaultRole::Ppic->value, false, false],
    'finance' => [DefaultRole::Finance->value, false, false],
]);

test('upcoming module entries are only listed for roles that can read them', function () {
    $ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);

    $this->actingAs($ppic)
        ->get(route('dashboard'))
        ->assertSee('Material')
        ->assertSee('Surat Jalan')
        ->assertDontSee('href="'.route('invoices.index').'"', escape: false)
        ->assertDontSee('href="'.route('payments.index').'"', escape: false);
});

test('a grant override reveals the menu entry', function () {
    $sales = User::factory()->create()->assignRole(DefaultRole::Sales->value);
    app(SetUserPermissionOverride::class)->handle($sales, 'user.read', OverrideEffect::Grant);

    $this->actingAs($sales)
        ->get(route('dashboard'))
        ->assertSee('href="'.route('users.index').'"', escape: false)
        ->assertDontSee('href="'.route('roles.index').'"', escape: false);
});

test('a user without user.create does not see the new user button', function () {
    $management = User::factory()->create()->assignRole(DefaultRole::Management->value);
    $other = User::factory()->create()->assignRole(DefaultRole::Sales->value);

    $this->actingAs($management)
        ->get(route('users.index'))
        ->assertOk()
        ->assertDontSee(route('users.create'))
        ->assertDontSee(route('users.edit', $other))
        ->assertDontSee(route('users.deactivate', $other));
});

test('the master data menu follows the read permissions', function () {
    $sales = User::factory()->create()->assignRole(DefaultRole::Sales->value);

    $this->actingAs($sales)
        ->get(route('dashboard'))
        ->assertSee('href="'.route('customers.index').'"', escape: false)
        ->assertSee('href="'.route('products.index').'"', escape: false)
        ->assertDontSee('href="'.route('materials.index').'"', escape: false);

    $ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);

    $this->actingAs($ppic)
        ->get(route('dashboard'))
        ->assertSee('href="'.route('materials.index').'"', escape: false);
});

test('the reports link follows report.read', function () {
    $link = 'href="'.route('reports.index').'"';

    $this->actingAs(User::factory()->create()->assignRole(DefaultRole::Finance->value))
        ->get(route('dashboard'))
        ->assertSee($link, escape: false);

    $revoked = User::factory()->create()->assignRole(DefaultRole::Finance->value);
    app(SetUserPermissionOverride::class)->handle($revoked, 'report.read', OverrideEffect::Revoke);

    $this->actingAs($revoked)
        ->get(route('dashboard'))
        ->assertDontSee($link, escape: false);
});

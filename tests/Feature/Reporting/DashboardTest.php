<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Quotation\Models\Quotation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
});

test('guest is redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated user sees the dashboard with their name and a logout button', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create(['name' => 'Budi Santoso'])->assignRole(DefaultRole::Management->value);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertSee(route('logout'))
        ->assertSee('data-theme="acm"', escape: false);
});

function roleUser(?DefaultRole $role): User
{
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create();

    return $role ? $user->assignRole($role->value) : $user;
}

test('a user without dashboard.read gets 403 on the dashboard', function () {
    $this->actingAs(roleUser(null))->get(route('dashboard'))->assertForbidden();
});

test('every default role lands on the dashboard', function (DefaultRole $role) {
    $this->actingAs(roleUser($role))->get('/')->assertRedirect(route('dashboard'));
})->with(DefaultRole::cases());

test('a role with dashboard.read revoked lands on the first readable module', function (DefaultRole $role, string $expected) {
    $user = roleUser($role);
    app(SetUserPermissionOverride::class)->handle($user, 'dashboard.read', OverrideEffect::Revoke);

    $this->actingAs($user)->get('/')->assertRedirect(route($expected));
    $this->actingAs($user)->get(route('dashboard'))->assertForbidden();
})->with([
    'sales' => [DefaultRole::Sales, 'quotations.index'],
    'ppic' => [DefaultRole::Ppic, 'quotations.index'],
    'finance' => [DefaultRole::Finance, 'quotations.index'],
    'management' => [DefaultRole::Management, 'quotations.index'],
]);

test('a user with no readable module sees a plain message instead of a 403', function () {
    $this->actingAs(roleUser(null))
        ->get('/')
        ->assertOk()
        ->assertSee('Belum ada modul yang bisa Anda akses. Hubungi administrator.');
});

test('a user whose only permission is a granted override lands on that module', function () {
    $user = roleUser(null);
    app(SetUserPermissionOverride::class)->handle($user, 'customer.read', OverrideEffect::Grant);

    $this->actingAs($user)->get('/')->assertRedirect(route('customers.index'));
});

test('the dashboard shows formatted KPI values and last-year comparison', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10', 'grand_total' => 1_250_500]);
    Quotation::factory()->sent()->create(['document_date' => '2025-03-10', 'grand_total' => 1_000_000]);

    $this->actingAs(roleUser(DefaultRole::Management))
        ->get(route('dashboard', ['from' => '2026-03-01', 'to' => '2026-03-31', 'compare' => 1]))
        ->assertOk()
        ->assertSee('Rp 1.250.500')
        ->assertSee('Tahun lalu')
        ->assertSee('+25,1%');
});

test('a zero comparison value shows a dash instead of a percentage', function () {
    Quotation::factory()->sent()->create(['document_date' => '2026-03-10']);

    $this->actingAs(roleUser(DefaultRole::Management))
        ->get(route('dashboard', ['from' => '2026-03-01', 'to' => '2026-03-31', 'compare' => 1]))
        ->assertOk()
        ->assertDontSee('INF')
        ->assertSee('—');
});

test('invalid filters redirect back with errors instead of failing', function (array $query) {
    $this->actingAs(roleUser(DefaultRole::Management))
        ->get(route('dashboard', $query))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors();
})->with([
    'from after to' => [['from' => '2026-03-31', 'to' => '2026-03-01']],
    'bad date' => [['from' => 'not-a-date']],
    'impossible date' => [['to' => '2026-02-30']],
    'array dates' => [['from' => ['x'], 'to' => ['y']]],
    'array compare' => [['compare' => ['1']]],
]);

test('the dashboard runs a bounded number of queries even when comparing years', function () {
    Invoice::factory()->issued()->count(3)->create();
    PurchaseOrder::factory()->issued()->count(3)->create();
    $user = roleUser(DefaultRole::Management);

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('dashboard', ['compare' => 1]))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
});

test('login after visiting the dashboard as a guest lands on the landing page when dashboard.read is missing', function () {
    $user = roleUser(DefaultRole::Sales);
    app(SetUserPermissionOverride::class)->handle($user, 'dashboard.read', OverrideEffect::Revoke);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('home', absolute: false));

    $this->get(route('dashboard'))->assertForbidden();
});

test('login after visiting the dashboard as a guest returns to the dashboard when dashboard.read is held', function () {
    $user = roleUser(DefaultRole::Sales);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));
});

test('login keeps an intended URL that is not the dashboard even without permission there', function () {
    $user = roleUser(null);

    $this->get(route('invoices.index'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('invoices.index'));
});

test('year-over-year percentage over a range containing 29 February is correct end to end', function () {
    Quotation::factory()->sent()->create(['document_date' => '2028-02-29', 'grand_total' => 3_000_000]);
    Quotation::factory()->sent()->create(['document_date' => '2027-02-28', 'grand_total' => 2_000_000]);
    Quotation::factory()->sent()->create(['document_date' => '2027-03-16', 'grand_total' => 9_000_000]);

    $this->actingAs(roleUser(DefaultRole::Management))
        ->get(route('dashboard', ['from' => '2028-02-29', 'to' => '2028-03-15', 'compare' => 1]))
        ->assertOk()
        ->assertSee('28/02/2027')
        ->assertSee('Rp 3.000.000')
        ->assertSee('Rp 2.000.000')
        ->assertSee('+50,0%');
});

test('a user whose only permission is report.read lands on the reports index', function () {
    $user = roleUser(null);
    app(SetUserPermissionOverride::class)->handle($user, 'report.read', OverrideEffect::Grant);

    $this->actingAs($user)->get('/')->assertRedirect(route('reports.index'));
});

test('finance can export reports by default while sales can only read them', function () {
    $finance = roleUser(DefaultRole::Finance);
    $sales = roleUser(DefaultRole::Sales);

    expect($finance->can('report.print'))->toBeTrue()
        ->and($sales->can('report.print'))->toBeFalse()
        ->and($sales->can('report.read'))->toBeTrue();
});

<?php

use App\Domains\Shared\Models\TaxRate;
use App\Domains\Shared\Print\CompanyProfile;
use App\Domains\Shared\Support\PreflightCheck;
use App\Domains\Shared\Support\PreflightRunner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class, TaxRateSeeder::class]);
    config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
});

/**
 * The check with this name, from a fresh run.
 */
function preflightCheck(string $name, ?PreflightRunner $runner = null): PreflightCheck
{
    $check = collect(($runner ?? new PreflightRunner)->run())->first(fn (PreflightCheck $check): bool => str_starts_with($check->name, $name));

    expect($check)->not->toBeNull("No preflight check starts with [{$name}]");

    return $check;
}

function asProduction(): void
{
    app()->detectEnvironment(fn (): string => 'production');
    config(['app.debug' => false, 'app.url' => 'https://acm.example.com', 'app.super_admin.password' => 'secret-pass']);
}

test('every check passes on a healthy, seeded environment', function () {
    $failed = collect((new PreflightRunner)->run())->reject(fn (PreflightCheck $check): bool => $check->passed)->pluck('name')->all();

    expect($failed)->toBe([]);
});

test('the PHP version must be 8.5 or newer', function (string $version, bool $passes) {
    expect(preflightCheck('PHP version', new PreflightRunner(phpVersion: $version))->passed)->toBe($passes);
})->with([['8.4.9', false], ['8.5.0', true], ['8.5.12', true], ['9.0.0', true]]);

test('each required PHP extension is checked on its own', function (string $extension) {
    $runner = new PreflightRunner(extensionLoaded: fn (string $name): bool => $name !== $extension);

    $failed = collect($runner->run())->reject(fn (PreflightCheck $check): bool => $check->passed)->pluck('name')->all();

    expect($failed)->toBe(["PHP extension {$extension}"]);
})->with(PreflightRunner::REQUIRED_EXTENSIONS);

test('APP_KEY must be filled', function () {
    config(['app.key' => '']);

    expect(preflightCheck('APP_KEY')->passed)->toBeFalse();
});

test('in production APP_DEBUG must be false and APP_URL must use HTTPS', function () {
    asProduction();
    expect(preflightCheck('APP_DEBUG')->passed)->toBeTrue()->and(preflightCheck('APP_URL')->passed)->toBeTrue();

    config(['app.debug' => true]);
    expect(preflightCheck('APP_DEBUG')->passed)->toBeFalse();

    config(['app.url' => 'http://acm.example.com']);
    expect(preflightCheck('APP_URL')->passed)->toBeFalse();
});

test('outside production APP_DEBUG and APP_URL are not enforced', function () {
    config(['app.debug' => true, 'app.url' => 'http://localhost']);

    expect(preflightCheck('APP_DEBUG')->passed)->toBeTrue()->and(preflightCheck('APP_URL')->passed)->toBeTrue();
});

test('in production SUPER_ADMIN_PASSWORD must be filled', function () {
    asProduction();
    expect(preflightCheck('SUPER_ADMIN_PASSWORD')->passed)->toBeTrue();

    config(['app.super_admin.password' => null]);
    expect(preflightCheck('SUPER_ADMIN_PASSWORD')->passed)->toBeFalse();

    app()->detectEnvironment(fn (): string => 'local');
    expect(preflightCheck('SUPER_ADMIN_PASSWORD')->passed)->toBeTrue();
});

test('storage and bootstrap/cache must be writable directories', function () {
    $runner = new PreflightRunner(writablePaths: ['storage' => storage_path(), 'bootstrap/cache' => base_path('does-not-exist')]);

    expect(preflightCheck('storage is', $runner)->passed)->toBeTrue()
        ->and(preflightCheck('bootstrap/cache', $runner)->passed)->toBeFalse();
});

test('the database server version is shown and must be MySQL 8.0 or MariaDB 10.3 or newer', function (string $version, bool $passes) {
    $check = preflightCheck('MySQL server', new PreflightRunner(databaseVersion: $version));

    expect($check->passed)->toBe($passes)->and($check->detail)->toBe($version);
})->with([['5.7.44', false], ['8.0.0', true], ['8.0.36-0ubuntu', true], ['9.7.1', true]]);

test('a MariaDB server is judged by the MariaDB minimum', function (string $version, bool $passes) {
    $check = preflightCheck('MariaDB server', new PreflightRunner(databaseVersion: $version));

    expect($check->passed)->toBe($passes)->and($check->name)->toBe('MariaDB server >= '.PreflightRunner::MINIMUM_MARIADB);
})->with([['10.2.44-MariaDB', false], ['10.3.0-MariaDB', true], ['11.4.2-MariaDB-log', true]]);

test('a pending migration is reported', function () {
    expect(preflightCheck('No pending migrations')->passed)->toBeTrue();

    DB::table('migrations')->orderByDesc('id')->limit(1)->delete();
    $check = preflightCheck('No pending migrations');

    expect($check->passed)->toBeFalse()->and($check->detail)->toContain('1 pending');
});

test('a missing migrations table is reported as pending', function () {
    config(['database.migrations.table' => 'no_such_migrations_table']);
    app()->forgetInstance('migration.repository');
    app()->forgetInstance('migrator');

    $check = preflightCheck('No pending migrations');

    expect($check->passed)->toBeFalse()->and($check->detail)->toContain('migrations table missing');
});

test('both tax rates must be seeded', function () {
    expect(preflightCheck('Tax rates')->passed)->toBeTrue();

    TaxRate::query()->where('tax_type', 'pph23')->delete();
    $check = preflightCheck('Tax rates');

    expect($check->passed)->toBeFalse()->and($check->detail)->toBe('missing: pph23');

    TaxRate::query()->delete();
    expect(preflightCheck('Tax rates')->detail)->toBe('missing: ppn, pph23');
});

test('every default role must be seeded', function () {
    expect(preflightCheck('Roles')->passed)->toBeTrue();

    Role::query()->where('name', 'finance')->delete();
    $check = preflightCheck('Roles');

    expect($check->passed)->toBeFalse()->and($check->detail)->toBe('missing: finance');
});

test('an unreachable database fails the connection check and skips the other database checks', function () {
    config([
        'database.connections.unreachable' => [...config('database.connections.mysql'), 'host' => '127.0.0.1', 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    try {
        $checks = collect((new PreflightRunner)->run())->keyBy('name');
    } finally {
        config(['database.default' => 'mysql']);
    }

    expect($checks['Database connection']->passed)->toBeFalse()
        ->and($checks->keys()->filter(fn (string $name): bool => str_contains($name, 'server') || str_contains($name, 'migrations'))->all())->toBe([]);
});

test('the command prints OK per check, the database version and exits 0 when everything passes', function () {
    $this->artisan('app:preflight')
        ->expectsOutputToContain('OK    PHP version >= 8.5.0')
        ->expectsOutputToContain('OK    Roles are seeded')
        ->expectsOutputToContain('server >= ')
        ->expectsOutputToContain('All checks passed.')
        ->assertExitCode(0);
});

test('the command prints GAGAL for a failed check and exits non-zero', function () {
    TaxRate::query()->delete();
    asProduction();
    letterhead();
    config(['app.debug' => true]);

    $this->artisan('app:preflight')
        ->expectsOutputToContain('GAGAL Tax rates are seeded (missing: ppn, pph23)')
        ->expectsOutputToContain('GAGAL APP_DEBUG is false')
        ->expectsOutputToContain('OK    APP_KEY is set')
        ->expectsOutputToContain('2 check(s) failed')
        ->assertExitCode(1);
});

/**
 * Letterhead config with real (non-dummy) data and a logo file that is not the dummy logo; $dummy lists the
 * fields to put back to the built-in dummy value.
 *
 * @param  list<string>  $dummy  any of address, phone, email, npwp, bank_accounts, logo
 */
function letterhead(array $dummy = []): void
{
    $logo = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($logo, 'not the dummy logo '.uniqid());

    config([
        'company.name' => 'PT Klien Nyata',
        'company.address' => in_array('address', $dummy, true) ? CompanyProfile::DUMMY_ADDRESS : 'Jl. Nyata No. 1, Jakarta',
        'company.phone' => in_array('phone', $dummy, true) ? CompanyProfile::DUMMY_PHONE : '(021) 555-0000',
        'company.email' => in_array('email', $dummy, true) ? CompanyProfile::DUMMY_EMAIL : 'info@klien-nyata.co.id',
        'company.npwp' => in_array('npwp', $dummy, true) ? CompanyProfile::DUMMY_NPWP : '99.888.777.6-543.000',
        'company.bank_accounts' => in_array('bank_accounts', $dummy, true) ? CompanyProfile::DUMMY_BANK_ACCOUNTS : 'BCA 111 a.n. PT Klien Nyata',
        'company.logo_path' => in_array('logo', $dummy, true) ? CompanyProfile::DUMMY_LOGO_PATH : $logo,
    ]);
}

test('the dummy letterhead constants match the shipped defaults and the dummy logo file', function () {
    expect(hash_file('sha256', base_path(CompanyProfile::DUMMY_LOGO_PATH)))->toBe(CompanyProfile::DUMMY_LOGO_SHA256)
        ->and(config('company.name'))->toBe(env('COMPANY_NAME', CompanyProfile::NAME))
        ->and(config('company.address'))->toBe(env('COMPANY_ADDRESS', CompanyProfile::DUMMY_ADDRESS));
});

test('in production dummy letterhead data fails the preflight and names the fields', function () {
    asProduction();
    letterhead(['address', 'phone', 'email', 'npwp', 'bank_accounts', 'logo']);

    $check = preflightCheck('Company letterhead');

    expect($check->passed)->toBeFalse()->and($check->detail)->toBe('dummy data: address, phone, email, npwp, bank_accounts, logo');
});

test('in production each dummy field fails the preflight on its own', function (string $field) {
    asProduction();
    letterhead([$field]);

    $check = preflightCheck('Company letterhead');

    expect($check->passed)->toBeFalse()->and($check->detail)->toBe("dummy data: {$field}");
})->with(['address', 'phone', 'email', 'npwp', 'bank_accounts', 'logo']);

test('in production a real letterhead and a real logo pass', function () {
    asProduction();
    letterhead();

    $check = preflightCheck('Company letterhead');

    expect($check->passed)->toBeTrue()->and($check->detail)->toBe('');
});

test('a renamed copy of the dummy logo is still recognised by its content', function () {
    asProduction();
    letterhead();
    $copy = tempnam(sys_get_temp_dir(), 'copy');
    copy(base_path(CompanyProfile::DUMMY_LOGO_PATH), $copy);
    config(['company.logo_path' => $copy]);

    expect(preflightCheck('Company letterhead')->detail)->toBe('dummy data: logo');
});

test('a missing logo file is not reported as the dummy logo', function () {
    asProduction();
    letterhead();
    config(['company.logo_path' => '/no/such/logo.png']);

    expect(preflightCheck('Company letterhead')->passed)->toBeTrue();
});

test('outside production dummy letterhead data is only a note and the check still passes', function () {
    letterhead(['address', 'phone', 'email', 'npwp', 'bank_accounts', 'logo']);

    $check = preflightCheck('Company letterhead');

    expect($check->passed)->toBeTrue()->and($check->detail)->toContain('dummy data: address, phone, email, npwp, bank_accounts, logo');
});

test('the command exits non-zero in production while the letterhead is dummy', function () {
    asProduction();
    letterhead(['address']);

    $this->artisan('app:preflight')
        ->expectsOutputToContain('GAGAL Company letterhead is not dummy data (dummy data: address)')
        ->assertExitCode(1);
});

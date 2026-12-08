<?php

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('Super Admin is created with the password from the environment', function () {
    config([
        'app.super_admin.email' => 'admin@acm.test',
        'app.super_admin.password' => 'Secret-From-Env-123',
    ]);

    $this->seed(SuperAdminSeeder::class);

    $superAdmin = User::query()->where('email', 'admin@acm.test')->sole();
    expect(Hash::check('Secret-From-Env-123', $superAdmin->password))->toBeTrue();
});

test('without an environment password, the fallback is used outside production', function () {
    config(['app.super_admin.password' => null]);

    $this->seed(SuperAdminSeeder::class);

    $superAdmin = User::query()->where('email', config('app.super_admin.email'))->sole();
    expect(Hash::check(config('app.super_admin.fallback_password'), $superAdmin->password))->toBeTrue();
});

test('in production, the seeder refuses to run without an environment password', function () {
    config(['app.super_admin.password' => null]);
    $this->app->detectEnvironment(fn () => 'production');

    app(SuperAdminSeeder::class)->run();
})->throws(RuntimeException::class);

test('rerunning the seeder does not overwrite a changed password', function () {
    $this->seed(SuperAdminSeeder::class);
    $superAdmin = User::query()->where('email', config('app.super_admin.email'))->sole();
    $superAdmin->update(['password' => 'New-Admin-Password-9']);

    $this->seed(SuperAdminSeeder::class);

    expect(Hash::check('New-Admin-Password-9', $superAdmin->fresh()->password))->toBeTrue()
        ->and(User::query()->where('email', config('app.super_admin.email'))->count())->toBe(1);
});

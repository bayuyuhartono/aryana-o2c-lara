<?php

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('super admin dibuat dengan password dari env', function () {
    config([
        'app.super_admin.email' => 'admin@acm.test',
        'app.super_admin.password' => 'Rahasia-Dari-Env-123',
    ]);

    $this->seed(SuperAdminSeeder::class);

    $superAdmin = User::query()->where('email', 'admin@acm.test')->sole();
    expect(Hash::check('Rahasia-Dari-Env-123', $superAdmin->password))->toBeTrue();
});

test('tanpa env, password memakai fallback di luar production', function () {
    config(['app.super_admin.password' => null]);

    $this->seed(SuperAdminSeeder::class);

    $superAdmin = User::query()->where('email', config('app.super_admin.email'))->sole();
    expect(Hash::check(config('app.super_admin.fallback_password'), $superAdmin->password))->toBeTrue();
});

test('di production seeder menolak jalan tanpa password dari env', function () {
    config(['app.super_admin.password' => null]);
    $this->app->detectEnvironment(fn () => 'production');

    app(SuperAdminSeeder::class)->run();
})->throws(RuntimeException::class);

test('menjalankan ulang seeder tidak menimpa password yang sudah diganti', function () {
    $this->seed(SuperAdminSeeder::class);
    $superAdmin = User::query()->where('email', config('app.super_admin.email'))->sole();
    $superAdmin->update(['password' => 'Password-Baru-Admin-9']);

    $this->seed(SuperAdminSeeder::class);

    expect(Hash::check('Password-Baru-Admin-9', $superAdmin->fresh()->password))->toBeTrue()
        ->and(User::query()->where('email', config('app.super_admin.email'))->count())->toBe(1);
});

<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('db:seed hanya membuat akun Super Admin, tanpa akun contoh', function () {
    $this->seed();

    expect(User::query()->pluck('email')->all())->toBe([config('app.super_admin.email')]);
});

test('akun contoh test@example.com tidak bisa login setelah db:seed', function () {
    $this->seed();

    $this->post(route('login.store'), [
        'email' => 'test@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('Super Admin hasil db:seed bisa login dengan password dari env', function () {
    config(['app.super_admin.password' => 'Rahasia-Dari-Env-123']);
    $this->seed();

    $this->post(route('login.store'), [
        'email' => config('app.super_admin.email'),
        'password' => 'Rahasia-Dari-Env-123',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs(User::query()->where('email', config('app.super_admin.email'))->sole());
});

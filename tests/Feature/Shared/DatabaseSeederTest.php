<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('db:seed creates only the Super Admin account, without a sample account', function () {
    $this->seed();

    expect(User::query()->pluck('email')->all())->toBe([config('app.super_admin.email')]);
});

test('sample account test@example.com cannot log in after db:seed', function () {
    $this->seed();

    $this->post(route('login.store'), [
        'email' => 'test@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('the seeded Super Admin can log in with the password from the environment', function () {
    config(['app.super_admin.password' => 'Secret-From-Env-123']);
    $this->seed();

    $this->post(route('login.store'), [
        'email' => config('app.super_admin.email'),
        'password' => 'Secret-From-Env-123',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs(User::query()->where('email', config('app.super_admin.email'))->sole());
});

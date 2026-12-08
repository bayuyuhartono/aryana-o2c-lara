<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
});

test('an inactive user cannot log in and gets a clear message', function () {
    $user = User::factory()->inactive()->create();

    $this->from(route('login'))
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.']);

    $this->assertGuest();
});

test('an inactive user with a wrong password gets the generic error', function () {
    $user = User::factory()->inactive()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'Email atau password salah.']);
});

test('a user deactivated mid-session is logged out on the next request', function () {
    $this->seed(RoleSeeder::class);
    $superAdmin = User::factory()->create()->assignRole('super-admin');
    $user = User::factory()->create()->assignRole('sales');

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $this->actingAs($superAdmin)->patch(route('users.deactivate', $user));

    $this->actingAs(User::query()->find($user->id))
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', 'Akun Anda dinonaktifkan. Hubungi Super Admin.');

    $this->assertGuest();
});

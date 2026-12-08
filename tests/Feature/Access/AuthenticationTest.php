<?php

use App\Domains\Access\Http\Requests\LoginRequest;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
});

test('guest can view the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('name="email"', escape: false)
        ->assertSee('name="password"', escape: false);
});

test('user logs in with valid credentials and is sent to the dashboard', function () {
    $user = User::factory()->create();
    $this->get(route('login'));
    $sessionIdBeforeLogin = session()->getId();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($sessionIdBeforeLogin);
});

test('login fails with a wrong password', function () {
    $user = User::factory()->create();

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Email atau password salah.'])
        ->assertSessionHasInput('email', $user->email)
        ->assertSessionMissing('_old_input.password');

    $this->assertGuest();
});

test('login fails for an unknown email', function () {
    $this->post(route('login.store'), [
        'email' => 'nobody@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('login validates required fields', function (array $payload, string $field) {
    $this->post(route('login.store'), $payload)->assertSessionHasErrors($field);

    $this->assertGuest();
})->with([
    'missing email' => [['password' => 'password'], 'email'],
    'invalid email' => [['email' => 'not-an-email', 'password' => 'password'], 'email'],
    'missing password' => [['email' => 'user@example.com'], 'password'],
]);

test('login is rate limited after too many failed attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, LoginRequest::MAX_ATTEMPTS) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Terlalu banyak percobaan login');
    $this->assertGuest();
});

test('authenticated user can log out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('guest cannot hit the logout route', function () {
    $this->post(route('logout'))->assertRedirect(route('login'));
});

test('authenticated user cannot open the login page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('login'))
        ->assertRedirect(route('dashboard'));
});

test('the seeded super admin can log in', function () {
    config(['app.super_admin.password' => 'Secret-Test#2026']);
    $this->seed(SuperAdminSeeder::class);

    $this->post(route('login.store'), [
        'email' => config('app.super_admin.email'),
        'password' => 'Secret-Test#2026',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs(User::query()->where('email', config('app.super_admin.email'))->sole());
    $this->get(route('dashboard'))->assertOk()->assertSee(config('app.super_admin.name'));
});

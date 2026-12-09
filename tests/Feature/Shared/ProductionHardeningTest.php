<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
});

afterEach(function () {
    URL::forceHttps(false);
    URL::forceScheme(null);
});

test('H3 every generated URL is forced to https in production', function () {
    URL::forceScheme('http');
    expect(url('/dashboard'))->toStartWith('http://');

    app()['env'] = 'production';
    (new AppServiceProvider(app()))->boot();

    expect(url('/dashboard'))->toStartWith('https://')
        ->and(route('login'))->toStartWith('https://')
        ->and(asset('build/app.css'))->toStartWith('https://');
});

test('H3 URLs are not forced to https outside production', function () {
    URL::forceScheme('http');

    app()['env'] = 'local';
    (new AppServiceProvider(app()))->boot();

    expect(url('/dashboard'))->toStartWith('http://');
});

test('H3 the production block in .env.example documents the required settings', function () {
    $example = file_get_contents(base_path('.env.example'));

    foreach (['# APP_ENV=production', '# APP_DEBUG=false', '# SESSION_SECURE_COOKIE=true', '# QUEUE_CONNECTION=sync', '# SUPER_ADMIN_PASSWORD='] as $line) {
        expect($example)->toContain($line);
    }
});

test('H3 error pages are in Indonesian, styled, and never leak details', function (int $status, string $expected) {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_test/error', fn () => abort($status, 'SECRET internal detail /var/www/app'));

    $response = $this->get('/_test/error')->assertStatus($status);

    $response->assertSee($expected)
        ->assertSee((string) $status)
        ->assertSee('Kembali ke beranda')
        ->assertSee('data-theme="acm"', escape: false)
        ->assertDontSee('SECRET')
        ->assertDontSee('/var/www');
})->with([
    '403' => [403, 'Anda tidak punya hak untuk membuka halaman ini.'],
    '404' => [404, 'Halaman yang Anda cari tidak ada'],
    '419' => [419, 'Sesi Anda telah berakhir'],
    '500' => [500, 'Terjadi kesalahan di sisi kami'],
]);

test('H3 an unexpected exception renders the Indonesian 500 page without the exception message', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('SECRET stack detail'));

    $this->get('/_test/boom')
        ->assertStatus(500)
        ->assertSee('Terjadi kesalahan')
        ->assertDontSee('SECRET stack detail');
});

test('H3 an unknown URL shows the Indonesian 404 page and a forbidden page shows 403 to a signed-in user', function () {
    $this->get('/no/such/page')->assertNotFound()->assertSee('Halaman tidak ditemukan');

    $this->actingAs(User::factory()->create())->get(route('users.index'))->assertForbidden()->assertSee('Akses ditolak');
});

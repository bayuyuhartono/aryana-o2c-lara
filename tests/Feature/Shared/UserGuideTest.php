<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Shared\Support\UserGuide;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
});

function guideUser(DefaultRole $role): User
{
    return User::factory()->create()->assignRole($role->value);
}

test('a guest is sent to the login page', function () {
    $this->get('/docs')->assertRedirect(route('login'));
});

test('every role can open the guide at /docs', function (DefaultRole $role) {
    $this->actingAs(guideUser($role))->get('/docs')->assertOk()
        ->assertSee('Panduan Pengguna')
        ->assertSee('Cara memakai ACM O2C, dari quotation sampai pembayaran.');
})->with(DefaultRole::cases());

test('a user with no permissions at all can still open the guide', function () {
    $this->actingAs(User::factory()->create())->get(route('docs'))->assertOk()->assertSee('data-guide-content', false);
});

test('the contents list links to every section heading of the guide', function () {
    $guide = app(UserGuide::class)->render();
    $html = $this->actingAs(guideUser(DefaultRole::Sales))->get(route('docs'))->assertOk()->getContent();

    expect(array_column($guide['sections'], 'title'))->toBe([
        'Pengantar', 'Masuk dan hak akses', 'Tampilan dan navigasi', 'Data master', 'Quotation', 'Purchase Order',
        'Surat Jalan', 'Invoice', 'Pembayaran dan kwitansi', 'Cetak dokumen', 'Laporan', 'Administrasi', 'Pesan yang sering muncul',
    ]);

    foreach ($guide['sections'] as $section) {
        expect($html)->toContain('href="#'.$section['id'].'"')->toContain('<h2 id="'.$section['id'].'">');
    }
});

test('heading ids are unique even when a sub-heading repeats a section title', function () {
    preg_match_all('/<h[23] id="([^"]+)"/', app(UserGuide::class)->render()['html'], $matches);

    expect($matches[1])->not->toBeEmpty()->and(array_unique($matches[1]))->toHaveCount(count($matches[1]));
});

test('the guide renders tables inside a scroll wrapper and shows the document flow diagram', function () {
    $html = app(UserGuide::class)->render()['html'];

    expect($html)->toContain('<div class="overflow-x-auto"><table class="table table-sm">')
        ->toContain('data-guide-flow')
        ->toContain('Pesanan tanpa quotation langsung masuk sebagai Purchase Order')
        ->not->toContain('[[alur-dokumen]]')
        ->not->toContain('<table>');
});

test('raw html and unsafe links in the markdown never reach the page', function () {
    $html = app(UserGuide::class)->renderMarkdown(implode("\n\n", [
        '## Judul',
        '<script>alert(1)</script>',
        '<img src="x" onerror="alert(2)">',
        '[klik](javascript:alert(3)) dan [data](data:text/html;base64,PHNjcmlwdD4=)',
        '<b onmouseover="alert(4)">tebal</b>',
    ]))['html'];

    expect($html)->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('onmouseover')
        ->not->toContain('javascript:')
        ->not->toContain('data:text/html')
        ->toContain('<h2 id="judul">Judul</h2>');
});

test('the guide source itself renders without raw html', function () {
    expect(app(UserGuide::class)->render()['html'])->not->toContain('<script')->not->toContain('javascript:');
});

test('the guide wording matches the app: master lists have no date filter and voided documents can be printed', function () {
    $markdown = file_get_contents(base_path(UserGuide::SOURCE_PATH));

    expect($markdown)->toContain('daftar data master punya kotak **Cari** (kode atau nama) dan pilihan Aktif/Nonaktif')
        ->toContain('sudah terbit atau sudah di-void')
        ->toContain('| Pesan diawali dengan |')
        ->toContain('Selesaikan (verifikasi/tolak/hapus) pembayaran yang menunggu verifikasi dulu');
});

test('the sidebar has a help section linking to the guide, marked active on the guide page', function () {
    $user = guideUser(DefaultRole::Finance);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee('Bantuan')
        ->assertSee('href="'.route('docs').'"', false);

    $html = $this->actingAs($user)->get(route('docs'))->assertOk()->getContent();

    expect($html)->toMatch('#href="'.preg_quote(route('docs'), '#').'" title="Panduan Pengguna"\\s+aria-current="page"#');
});

test('the contents list collapses on small screens and sticks beside the text on large screens', function () {
    $this->actingAs(guideUser(DefaultRole::Ppic))->get(route('docs'))->assertOk()
        ->assertSee('data-guide-toc', false)
        ->assertSee('lg:sticky', false)
        ->assertSee('<details class="card border border-base-300 bg-base-100 lg:hidden">', false)
        ->assertSee('lg:grid-cols-[15rem_minmax(0,1fr)]', false);
});

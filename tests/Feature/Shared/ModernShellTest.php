<?php

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Payment\Models\Payment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    config(['app.name' => 'ACM O2C']);
    $this->seed(RoleSeeder::class);
});

function shellUser(DefaultRole $role, string $name = 'Budi Santoso'): User
{
    return User::factory()->create(['name' => $name])->assignRole($role->value);
}

test('the sidebar header shows only the logo, with the company name as its alt text, never the framework name', function () {
    $html = $this->actingAs(shellUser(DefaultRole::Management))->get(route('dashboard'))->assertOk()->assertDontSee('Laravel')->getContent();
    $header = Str::between($html, 'sb-header', 'data-sidebar-toggle');

    expect($header)->toContain('src="'.route('company.logo').'" alt="PT Aryana Catur Mandiri" data-company-logo')
        ->toContain('h-9 max-w-40')
        ->not->toContain('line-clamp-2')
        ->not->toContain('sb-label');
});

test('without a logo file the sidebar header shows the initials in a primary box, named for screen readers', function () {
    config(['company.logo_path' => '/no/such/logo.png']);

    $this->actingAs(shellUser(DefaultRole::Management))->get(route('dashboard'))->assertOk()
        ->assertSee('data-company-initials', false)->assertDontSee('data-company-logo', false)
        ->assertSee('<span class="sr-only">PT Aryana Catur Mandiri</span>', false);
});

test('the company logo route serves the image and is a 404 without one', function () {
    $this->get(route('company.logo'))->assertOk()->assertHeader('Content-Type', 'image/png');

    config(['company.logo_path' => '']);
    $this->get(route('company.logo'))->assertNotFound();
});

test('every menu item has an icon and the active one is marked', function () {
    $response = $this->actingAs(shellUser(DefaultRole::Management))->get(route('quotations.index'))->assertOk();
    $html = $response->getContent();

    expect(preg_match_all('/<a href="[^"]+" title="[^"]+"[^>]*class="[^"]*sb-link[^"]*"[^>]*>\s*<svg/', $html))->toBeGreaterThanOrEqual(10);
    expect($html)->toMatch('/<a href="'.preg_quote(route('quotations.index'), '/').'" title="Quotation"\s+aria-current="page"\s+class="[^"]*menu-active/');
    expect($html)->not->toMatch('/<a href="'.preg_quote(route('invoices.index'), '/').'"[^>]*menu-active/');
});

test('the profile card shows the name, the role and a logout button', function () {
    $this->actingAs(shellUser(DefaultRole::Finance, 'Siti Rahma'))->get(route('invoices.index'))->assertOk()
        ->assertSee('data-profile-card', false)->assertSee('Siti Rahma')->assertSee('Finance / Accounting')->assertSee(route('logout'), false);
});

test('the pending payment badge appears only for users who may verify, with the right count', function () {
    Payment::factory()->count(3)->create();
    Payment::factory()->verified()->create();
    Payment::factory()->rejected()->create();

    $this->actingAs(shellUser(DefaultRole::Finance))->get(route('payments.index'))->assertOk()
        ->assertSee('data-pending-payments', false)->assertSeeInOrder(['data-pending-payments', '>3<'], false);

    $this->actingAs(shellUser(DefaultRole::Sales))->get(route('payments.index'))->assertOk()
        ->assertSee('Pembayaran')->assertDontSee('data-pending-payments', false);
});

test('the pending payment badge disappears without pending payments and when approve is revoked', function () {
    Payment::factory()->verified()->create();
    $finance = shellUser(DefaultRole::Finance);

    $this->actingAs($finance)->get(route('payments.index'))->assertDontSee('data-pending-payments', false);

    Payment::factory()->create();
    $this->get(route('payments.index'))->assertSee('data-pending-payments', false);

    app(SetUserPermissionOverride::class)->handle($finance, 'payment.approve', OverrideEffect::Revoke);
    $this->get(route('payments.index'))->assertDontSee('data-pending-payments', false);
});

test('the layout offers the collapse toggle, the mobile drawer and restores the collapsed state before paint', function () {
    $this->actingAs(shellUser(DefaultRole::Management))->get(route('dashboard'))->assertOk()
        ->assertSee('data-sidebar-toggle', false)
        ->assertSee('acm.sidebar', false)
        ->assertSee('id="app-drawer"', false)
        ->assertSee('lg:drawer-open', false)
        ->assertSee('aria-label="Buka menu"', false)
        ->assertSee('aria-label="Tutup menu"', false);
});

test('the login page is a split screen with a hidden-on-mobile brand panel, a password toggle and a submit lock', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee('data-auth-panel', false)
        ->assertSee('hidden', false)
        ->assertSee('lg:grid-cols-2', false)
        ->assertSee('lg:flex', false)
        ->assertDontSee('Quotation sampai pelunasan dalam satu alur')
        ->assertSee('PT Aryana Catur Mandiri')
        ->assertSee('data-password-toggle="password"', false)
        ->assertSee('aria-pressed="false"', false)
        ->assertSee('aria-label="Tampilkan password"', false)
        ->assertSee('data-submit-lock', false)
        ->assertSee('data-submit-spinner', false)
        ->assertDontSee('Laravel');
});

test('the login brand panel centres a large company logo and name in place of a tagline', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();
    $panel = Str::between($html, 'data-auth-panel', '</aside>');

    expect($panel)->toContain('data-auth-hero')
        ->toContain('data-company-logo')
        ->toContain('h-32')
        ->toContain('PT Aryana Catur Mandiri')
        ->not->toContain('data-company-initials')
        ->and(substr_count($panel, 'data-company-logo'))->toBe(1);
});

test('without a logo file the login brand panel shows large initials instead', function () {
    config(['company.logo_path' => '']);
    $panel = Str::between($this->get(route('login'))->assertOk()->getContent(), 'data-auth-panel', '</aside>');

    expect($panel)->toContain('data-company-initials')->toContain('size-28')->toContain('>AC<')->not->toContain('data-company-logo');
});

test('a failed or throttled login shows a clear error alert', function () {
    $this->from(route('login'))->followingRedirects()->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong'])
        ->assertSee('role="alert"', false)->assertSee('data-login-alert', false);
});

test('the collapsed sidebar has a small initials mark next to the wide logo', function () {
    $this->actingAs(shellUser(DefaultRole::Management))->get(route('dashboard'))->assertOk()
        ->assertSee('data-company-logo', false)
        ->assertSee('sb-initials hidden', false)
        ->assertDontSee('truncate font-semibold', false);
});

test('index page filters use the shared responsive filter bar and a primary search button', function (string $route) {
    $this->actingAs(shellUser(DefaultRole::Management))->get(route($route))->assertOk()
        ->assertSee('filter-bar', false)
        ->assertSee('btn btn-primary">Cari<', false);
})->with(['quotations.index', 'purchase-orders.index', 'delivery-notes.index', 'invoices.index', 'payments.index', 'materials.index', 'customers.index', 'products.index']);

test('the company logo route never serves a file that is not a raster image', function (string $extension) {
    $path = sys_get_temp_dir().'/logo-test-'.uniqid().'.'.$extension;
    file_put_contents($path, '<?php echo "SECRET-CONTENT";');
    config(['company.logo_path' => $path]);

    try {
        $this->get(route('company.logo'))->assertNotFound()->assertDontSee('SECRET-CONTENT');
    } finally {
        unlink($path);
    }
})->with(['svg', 'php', 'txt', 'html', 'pdf']);

test('the company logo route still serves every allowed raster type', function (string $extension) {
    $path = sys_get_temp_dir().'/logo-test-'.uniqid().'.'.$extension;
    copy(base_path('resources/images/company-logo.png'), $path);
    config(['company.logo_path' => $path]);

    try {
        $this->get(route('company.logo'))->assertOk();
    } finally {
        unlink($path);
    }
})->with(['png', 'jpg', 'jpeg', 'gif', 'webp', 'PNG']);

/**
 * How many queries rendering a page ran against the payments table.
 */
function paymentQueryCount(User $user): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->actingAs($user)->get(route('quotations.index'))->assertOk();

    return collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from `payments`'))->count();
}

test('the pending badge costs exactly one query on the payments table', function () {
    Payment::factory()->count(2)->create();

    expect(paymentQueryCount(shellUser(DefaultRole::Finance)))->toBe(1);
});

test('users who cannot verify payments cause no query on the payments table', function () {
    Payment::factory()->count(2)->create();

    expect(paymentQueryCount(shellUser(DefaultRole::Sales)))->toBe(0);
});

test('every layout links the favicon set and the icon files are real images', function () {
    $pages = [
        'login' => $this->get(route('login'))->assertOk()->getContent(),
        'error page' => $this->get('/no-such-page-'.uniqid())->assertNotFound()->getContent(),
        'dashboard' => $this->actingAs(shellUser(DefaultRole::Management))->get(route('dashboard'))->assertOk()->getContent(),
    ];

    foreach ($pages as $html) {
        expect($html)->toContain('rel="icon" href="'.asset('favicon.ico').'"')
            ->toContain('href="'.asset('favicon.svg').'" type="image/svg+xml"')
            ->toContain('rel="apple-touch-icon" href="'.asset('apple-touch-icon.png').'"');
    }

    expect(file_get_contents(public_path('favicon.ico'), length: 4))->toBe("\x00\x00\x01\x00")
        ->and(getimagesize(public_path('apple-touch-icon.png')))->toMatchArray([0 => 180, 1 => 180])
        ->and(file_get_contents(public_path('favicon.svg')))->toStartWith('<svg');
});

test('the app name falls back to ACM O2C, never the framework name', function () {
    expect(file_get_contents(base_path('config/app.php')))->toContain("env('APP_NAME', 'ACM O2C')");
});

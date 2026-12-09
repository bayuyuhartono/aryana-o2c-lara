<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed([RoleSeeder::class, TaxRateSeeder::class]);
    $this->customer = Customer::factory()->create(['company_name' => 'PT Pelanggan']);
    $this->product = Product::factory()->create(['standard_price' => 750_000]);
});

function quotationUser(?DefaultRole $role = DefaultRole::Sales): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quotationPayload(array $overrides = []): array
{
    return [
        'customer_id' => test()->customer->id,
        'document_date' => '2026-12-09',
        'valid_until' => '2027-01-08',
        'apply_vat' => '1',
        'items' => [['product_id' => test()->product->id, 'quantity' => '2', 'unit_price' => '750000']],
        ...$overrides,
    ];
}

/**
 * @return array<string, array{string, string}>
 */
function writeRequests(Quotation $quotation): array
{
    return [
        'store' => ['post', route('quotations.store')],
        'update' => ['put', route('quotations.update', $quotation)],
        'destroy' => ['delete', route('quotations.destroy', $quotation)],
        'send' => ['post', route('quotations.send', $quotation)],
        'approve' => ['post', route('quotations.approve', $quotation)],
        'reject' => ['post', route('quotations.reject', $quotation)],
        'void' => ['post', route('quotations.void', $quotation)],
        'duplicate' => ['post', route('quotations.duplicate', $quotation)],
    ];
}

test('guests are redirected to login', function () {
    $this->get(route('quotations.index'))->assertRedirect(route('login'));
});

test('sales can take a quotation from draft to approved', function () {
    $this->actingAs(quotationUser());
    $this->get(route('quotations.create'))->assertOk()->assertSee('data-price="750000"', false);

    $this->post(route('quotations.store'), quotationPayload(['grand_total' => 1, 'number' => 'FAKE', 'status' => 'approved']))
        ->assertSessionHasNoErrors();
    $quotation = Quotation::query()->sole();
    expect($quotation)->status->toBe(QuotationStatus::Draft)->number->toBeNull()->grand_total->toBe(1_665_000);

    $this->get(route('quotations.edit', $quotation))->assertOk();
    $this->put(route('quotations.update', $quotation), quotationPayload(['notes' => 'Revised']))->assertSessionHasNoErrors();
    $this->post(route('quotations.send', $quotation))->assertSessionHas('success');
    $this->post(route('quotations.approve', $quotation))->assertSessionHas('success');

    expect($quotation->fresh()->status)->toBe(QuotationStatus::Approved);
    $this->get(route('quotations.show', $quotation))->assertOk()
        ->assertSee('QT-ACM/2026/12/001')->assertSee('Rp 1.665.000')->assertSee('PT Pelanggan')->assertSee('Disetujui');
});

test('read-only roles can view but not change quotations', function (DefaultRole $role) {
    $quotation = Quotation::factory()->sent()->create();
    $this->actingAs(quotationUser($role));

    $this->get(route('quotations.index'))->assertOk()->assertDontSee(route('quotations.create'));
    $this->get(route('quotations.show', $quotation))->assertOk()
        ->assertDontSee(route('quotations.approve', $quotation))
        ->assertDontSee(route('quotations.void', $quotation))
        ->assertDontSee(route('quotations.duplicate', $quotation));
    $this->get(route('quotations.create'))->assertForbidden();
    $this->get(route('quotations.edit', $quotation))->assertForbidden();

    foreach (writeRequests($quotation) as $name => [$method, $url]) {
        expect($this->{$method}($url, quotationPayload(['void_reason' => 'x']))->status())->toBe(403, $name);
    }

    expect($quotation->fresh()->status)->toBe(QuotationStatus::Sent)->and(Quotation::query()->count())->toBe(1);
})->with([DefaultRole::Ppic, DefaultRole::Finance, DefaultRole::Management]);

test('a user without quotation permissions gets 403', function () {
    $quotation = Quotation::factory()->create();
    $this->actingAs(quotationUser(null));

    $this->get(route('quotations.index'))->assertForbidden();
    $this->get(route('quotations.show', $quotation))->assertForbidden();
});

test('only the buttons for legal actions are shown', function (string $state, array $shown) {
    $quotation = Quotation::factory()->when($state !== 'draft', fn ($factory) => $factory->{$state}())->create();

    $response = $this->actingAs(quotationUser())->get(route('quotations.show', $quotation))->assertOk();

    foreach (['edit', 'send', 'approve', 'reject', 'void', 'duplicate'] as $action) {
        $needle = 'action="'.route("quotations.{$action}", $quotation).'"';
        $needle = $action === 'edit' ? 'href="'.route('quotations.edit', $quotation).'"' : $needle;

        in_array($action, $shown, true) ? $response->assertSee($needle, false) : $response->assertDontSee($needle, false);
    }
})->with([
    'draft' => ['draft', ['edit', 'send', 'duplicate']],
    'sent' => ['sent', ['approve', 'reject', 'void', 'duplicate']],
    'approved' => ['approved', ['void', 'duplicate']],
    'rejected' => ['rejected', ['duplicate']],
    'expired' => ['expired', ['duplicate']],
    'voided' => ['voided', ['duplicate']],
]);

test('manipulated requests on a non-draft show an error and change nothing', function (string $name) {
    $quotation = Quotation::factory()->approved()->create();
    [$method, $url] = writeRequests($quotation)[$name];

    $this->actingAs(quotationUser())->{$method}($url, quotationPayload())
        ->assertRedirect(route('quotations.show', $quotation))
        ->assertSessionHas('error');

    expect($quotation->fresh())->status->toBe(QuotationStatus::Approved)->subtotal->toBe(1_000_000);
})->with(['update', 'destroy', 'send', 'approve', 'reject']);

test('reject and void keep the reason, and void requires one', function () {
    [$first, $second] = Quotation::factory()->sent()->count(2)->create()->all();
    $this->actingAs(quotationUser());

    $this->post(route('quotations.void', $first), ['void_reason' => ''])->assertSessionHasErrors('void_reason');
    $this->post(route('quotations.void', $first), ['void_reason' => 'Wrong price']);
    $this->post(route('quotations.reject', $second), ['rejection_reason' => 'Too expensive']);

    expect($first->fresh())->status->toBe(QuotationStatus::Voided)->void_reason->toBe('Wrong price')
        ->and($second->fresh())->status->toBe(QuotationStatus::Rejected)->rejection_reason->toBe('Too expensive');
});

test('send errors are listed on the detail page', function () {
    $quotation = Quotation::factory()->create();
    $quotation->customer->update(['is_active' => false]);

    $this->actingAs(quotationUser())
        ->from(route('quotations.show', $quotation))
        ->followingRedirects()
        ->post(route('quotations.send', $quotation))
        ->assertSee('Klien ini nonaktif.');
});

test('a draft can be deleted and duplicated', function () {
    $quotation = Quotation::factory()->create();
    $this->actingAs(quotationUser());

    $this->post(route('quotations.duplicate', $quotation))->assertSessionHas('success');
    $this->delete(route('quotations.destroy', $quotation))->assertRedirect(route('quotations.index'));

    expect(Quotation::query()->count())->toBe(1);
});

test('the discount is only applied when its checkbox is ticked', function (array $input, int $discount) {
    $this->actingAs(quotationUser())->post(route('quotations.store'), quotationPayload([
        'discount_type' => 'percentage', 'discount_value' => '10', ...$input,
    ]))->assertSessionHasNoErrors();

    expect(Quotation::query()->sole()->discount_amount)->toBe($discount);
})->with([
    'unticked' => [[], 0],
    'ticked' => [['apply_discount' => '1'], 150_000],
]);

test('malformed input is rejected, not crashed on', function (string $field, mixed $value) {
    $payload = quotationPayload(['apply_discount' => '1', 'discount_type' => 'nominal', 'discount_value' => '1', $field => $value]);
    $this->actingAs(quotationUser());

    $this->postJson(route('quotations.store'), $payload)->assertUnprocessable();
    $this->from(route('quotations.create'))->followingRedirects()->post(route('quotations.store'), $payload)->assertOk();

    $this->assertDatabaseCount('quotations', 0);
})->with([
    'array customer' => ['customer_id', ['1']],
    'array document date' => ['document_date', ['x']],
    'array validity' => ['valid_until', ['x']],
    'array term' => ['payment_term_days', ['1']],
    'array notes' => ['notes', ['x']],
    'array terms note' => ['payment_terms_note', ['x']],
    'array discount type' => ['discount_type', ['nominal']],
    'array discount value' => ['discount_value', ['1']],
    'array vat flag' => ['apply_vat', ['1']],
    'array income tax flag' => ['apply_income_tax23', ['1']],
    'array discount flag' => ['apply_discount', ['1']],
    'odd discount flag' => ['apply_discount', 'yes please'],
    'fractional fixed discount' => ['discount_value', '1.50'],
    'items is a string' => ['items', 'broken'],
    'row is a string' => ['items', ['broken']],
    'array product' => ['items', [['product_id' => ['1'], 'quantity' => '1', 'unit_price' => '1']]],
    'array quantity' => ['items', [['product_id' => '1', 'quantity' => ['1'], 'unit_price' => '1']]],
    'array price' => ['items', [['product_id' => '1', 'quantity' => '1', 'unit_price' => ['1']]]],
    'array item notes' => ['items', [['product_id' => '1', 'quantity' => '1', 'unit_price' => '1', 'notes' => ['x']]]],
]);

test('malformed discount flags do not change an existing draft', function (string $flag) {
    $this->actingAs(quotationUser())->post(route('quotations.store'), quotationPayload([
        'apply_discount' => '1', 'discount_type' => 'nominal', 'discount_value' => '1000',
    ]));
    $quotation = Quotation::query()->sole();

    $this->putJson(route('quotations.update', $quotation), quotationPayload([$flag => ['1']]))
        ->assertUnprocessable()->assertJsonValidationErrors($flag);

    expect($quotation->fresh())->discount_amount->toBe(1000)->apply_vat->toBeTrue();
})->with(['apply_discount', 'apply_vat', 'apply_income_tax23']);

test('a saved discount can be resubmitted from the edit form unchanged', function (string $type, string $value) {
    $this->actingAs(quotationUser())->post(route('quotations.store'), quotationPayload([
        'apply_discount' => '1', 'discount_type' => $type, 'discount_value' => $value,
    ]))->assertSessionHasNoErrors();
    $quotation = Quotation::query()->sole();

    $this->get(route('quotations.edit', $quotation))->assertSee('name="discount_value" value="'.$value.'"', false);
})->with([['nominal', '500000'], ['percentage', '12.5']]);

test('malformed reasons are rejected', function (string $routeName, string $field) {
    $quotation = Quotation::factory()->sent()->create();

    $this->actingAs(quotationUser())->postJson(route($routeName, $quotation), [$field => ['x']])->assertUnprocessable();

    expect($quotation->fresh()->status)->toBe(QuotationStatus::Sent);
})->with([
    ['quotations.void', 'void_reason'],
    ['quotations.reject', 'rejection_reason'],
]);

test('the list can be filtered and ignores malformed filters', function (Closure $query, array $expected) {
    Quotation::factory()->sent()->create(['number' => 'QT-ACM/2026/11/001', 'document_date' => '2026-11-15', 'customer_id' => $this->customer->id]);
    Quotation::factory()->approved()->create(['number' => 'QT-ACM/2026/12/001', 'document_date' => '2026-12-01']);

    $quotations = $this->actingAs(quotationUser())->get(route('quotations.index', $query()))->assertOk()->viewData('quotations');

    expect($quotations->pluck('number')->all())->toBe($expected);
})->with([
    'all' => [fn () => [], ['QT-ACM/2026/12/001', 'QT-ACM/2026/11/001']],
    'number' => [fn () => ['search' => '2026/11'], ['QT-ACM/2026/11/001']],
    'status' => [fn () => ['status' => 'approved'], ['QT-ACM/2026/12/001']],
    'customer' => [fn () => ['customer_id' => test()->customer->id], ['QT-ACM/2026/11/001']],
    'date range' => [fn () => ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'], ['QT-ACM/2026/11/001']],
    'arrays' => [fn () => ['search' => ['x'], 'status' => ['x'], 'customer_id' => ['1'], 'date_from' => ['x']], ['QT-ACM/2026/12/001', 'QT-ACM/2026/11/001']],
]);

test('the sidebar links to quotations for readers only', function () {
    $link = 'href="'.route('quotations.index').'"';

    $this->actingAs(quotationUser())->get(route('dashboard'))->assertSee($link, false);
    $this->actingAs(quotationUser(null))->get(route('dashboard'))->assertDontSee($link, false);
});

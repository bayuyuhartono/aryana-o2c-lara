<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Material\Models\MaterialPriceHistory;
use App\Domains\Product\Models\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
});

function materialUser(?DefaultRole $role = DefaultRole::Ppic): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @return array<string, mixed>
 */
function materialPayload(array $overrides = []): array
{
    return ['code' => 'mat-900', 'name' => 'Iron plate', 'unit' => 'lembar', 'stock' => '2.5', 'latest_price' => '450000', ...$overrides];
}

test('guests are redirected to login', function () {
    $this->get(route('materials.index'))->assertRedirect(route('login'));
});

test('ppic can open every page and change materials', function () {
    $material = Material::factory()->create(['latest_price' => 1000]);
    $this->actingAs(materialUser());

    $this->get(route('materials.index'))->assertOk()->assertSee(route('materials.create'));
    $this->get(route('materials.create'))->assertOk();
    $this->get(route('materials.show', $material))->assertOk()->assertSee('Ubah harga');
    $this->get(route('materials.edit', $material))->assertOk();
    $this->post(route('materials.store'), materialPayload())->assertSessionHasNoErrors();
    $this->put(route('materials.update', $material), materialPayload(['code' => 'MAT-901']))->assertSessionHasNoErrors();
    $this->delete(route('materials.destroy', $material))->assertRedirect(route('materials.index'));
});

test('read-only roles can view but not change materials', function (DefaultRole $role) {
    $material = Material::factory()->create(['code' => 'MAT-001', 'latest_price' => 1000]);
    $this->actingAs(materialUser($role));

    $this->get(route('materials.index'))->assertOk()->assertSee('MAT-001')->assertDontSee(route('materials.create'));
    $this->get(route('materials.show', $material))->assertOk()
        ->assertDontSee(route('materials.price.update', $material))
        ->assertDontSee(route('materials.edit', $material))
        ->assertDontSee('delete-material-');
    $this->get(route('materials.create'))->assertForbidden();
    $this->post(route('materials.store'), materialPayload())->assertForbidden();
    $this->get(route('materials.edit', $material))->assertForbidden();
    $this->put(route('materials.update', $material), materialPayload())->assertForbidden();
    $this->put(route('materials.price.update', $material), ['new_price' => 2000])->assertForbidden();
    $this->patch(route('materials.deactivate', $material))->assertForbidden();
    $this->patch(route('materials.activate', $material))->assertForbidden();
    $this->delete(route('materials.destroy', $material))->assertForbidden();

    expect($material->fresh())->latest_price->toBe(1000)->is_active->toBeTrue()
        ->and(Material::query()->count())->toBe(1);
})->with([DefaultRole::Finance, DefaultRole::Management]);

test('users without material permissions get 403', function (?DefaultRole $role) {
    $material = Material::factory()->create();
    $this->actingAs(materialUser($role));

    $this->get(route('materials.index'))->assertForbidden();
    $this->get(route('materials.show', $material))->assertForbidden();
    $this->post(route('materials.store'), materialPayload())->assertForbidden();
})->with(['no role' => [null], 'sales' => [DefaultRole::Sales]]);

test('creating a material stores it with an initial price history by the acting user', function () {
    $user = materialUser();

    $response = $this->actingAs($user)->post(route('materials.store'), materialPayload());

    $material = Material::query()->sole();
    $response->assertRedirect(route('materials.show', $material))->assertSessionHas('success', 'Material Iron plate berhasil dibuat.');
    expect($material)->code->toBe('MAT-900')->latest_price->toBe(450000)->stock->toBe('2.5000')
        ->and($material->priceHistories()->sole())->source->toBe(PriceChangeSource::Initial)->changed_by->toBe($user->id);
});

test('invalid input is rejected', function (array $overrides, string $field) {
    Material::factory()->create(['code' => 'MAT-001']);

    $this->actingAs(materialUser())->post(route('materials.store'), materialPayload($overrides))->assertSessionHasErrors($field);

    expect(Material::query()->count())->toBe(1);
})->with([
    'duplicate code in another case' => [['code' => 'mat-001'], 'code'],
    'missing code' => [['code' => ''], 'code'],
    'code too long' => [['code' => str_repeat('A', 31)], 'code'],
    'missing name' => [['name' => ''], 'name'],
    'unknown unit' => [['unit' => 'box'], 'unit'],
    'negative stock' => [['stock' => '-1'], 'stock'],
    'five decimal stock' => [['stock' => '1.00001'], 'stock'],
    'missing price' => [['latest_price' => ''], 'latest_price'],
    'negative price' => [['latest_price' => '-1'], 'latest_price'],
    'decimal price' => [['latest_price' => '10.5'], 'latest_price'],
]);

test('editing updates the material but never its price', function () {
    $material = Material::factory()->create(['code' => 'MAT-001', 'latest_price' => 1000]);
    $this->actingAs(materialUser());

    $this->get(route('materials.edit', $material))->assertDontSee('name="latest_price"', false);
    $this->put(route('materials.update', $material), materialPayload(['code' => 'MAT-001', 'latest_price' => '1']))
        ->assertRedirect(route('materials.show', $material));

    expect($material->fresh())->name->toBe('Iron plate')->latest_price->toBe(1000)
        ->and(MaterialPriceHistory::query()->count())->toBe(0);
});

test('changing the price records a manual history row that is shown on the detail page', function () {
    $material = Material::factory()->create(['latest_price' => 1000]);
    $user = materialUser();

    $this->actingAs($user)->put(route('materials.price.update', $material), ['new_price' => '2500'])
        ->assertRedirect(route('materials.show', $material))
        ->assertSessionHas('success', 'Harga berhasil diubah.');

    expect($material->priceHistories()->sole())->source->toBe(PriceChangeSource::Manual)->changed_by->toBe($user->id);
    $this->get(route('materials.show', $material))
        ->assertSeeInOrder(['Riwayat harga', 'Rp 1.000', 'Rp 2.500', 'Ubah manual', $user->name]);
});

test('price history is listed newest first', function () {
    $material = Material::factory()->create(['latest_price' => 1000]);
    $this->actingAs(materialUser());
    $this->put(route('materials.price.update', $material), ['new_price' => 2000]);
    $this->travel(1)->minutes();
    $this->put(route('materials.price.update', $material), ['new_price' => 3000]);

    $histories = $this->get(route('materials.show', $material))->viewData('priceHistories');

    expect($histories->pluck('new_price')->all())->toBe([3000, 2000]);
});

test('deleting a material used in a BOM shows an error and keeps it', function () {
    $material = Material::factory()->create();
    Product::factory()->withBom([$material->id => '1'])->create();

    $this->actingAs(materialUser())
        ->from(route('materials.show', $material))
        ->delete(route('materials.destroy', $material))
        ->assertRedirect(route('materials.show', $material))
        ->assertSessionHas('error', 'Data masih dipakai di dokumen lain, nonaktifkan saja.');

    expect($material->fresh())->not->toBeNull();
});

test('a material can be deactivated and activated again', function () {
    $material = Material::factory()->create();
    $this->actingAs(materialUser());

    $this->patch(route('materials.deactivate', $material))->assertSessionHas('success');
    expect($material->fresh()->is_active)->toBeFalse();

    $this->patch(route('materials.activate', $material))->assertSessionHas('success');
    expect($material->fresh()->is_active)->toBeTrue();
});

test('the list can be searched and filtered by status', function (array $query, array $expectedCodes) {
    Material::factory()->create(['code' => 'MAT-001', 'name' => 'Iron pipe']);
    Material::factory()->create(['code' => 'MAT-002', 'name' => 'Rubber wheel']);
    Material::factory()->inactive()->create(['code' => 'OLD-001', 'name' => 'Old pipe']);

    $materials = $this->actingAs(materialUser())->get(route('materials.index', $query))->viewData('materials');

    expect($materials->pluck('code')->all())->toBe($expectedCodes);
})->with([
    'everything' => [[], ['MAT-001', 'MAT-002', 'OLD-001']],
    'by name' => [['search' => 'pipe'], ['MAT-001', 'OLD-001']],
    'by code' => [['search' => 'mat-002'], ['MAT-002']],
    'active only' => [['status' => 'active'], ['MAT-001', 'MAT-002']],
    'inactive only' => [['status' => 'inactive'], ['OLD-001']],
    'search with filter' => [['search' => 'pipe', 'status' => 'active'], ['MAT-001']],
]);

test('the list is paginated by 15', function () {
    Material::factory()->count(16)->create();

    $materials = $this->actingAs(materialUser())->get(route('materials.index'))->viewData('materials');

    expect($materials->perPage())->toBe(15)->and($materials->total())->toBe(16);
});

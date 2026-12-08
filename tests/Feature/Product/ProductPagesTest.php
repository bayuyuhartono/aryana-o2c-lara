<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Actions\DeleteProduct;
use App\Domains\Product\Models\Product;
use App\Domains\Shared\Exceptions\RecordInUse;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);

    $this->ppic = User::factory()->create()->assignRole(DefaultRole::Ppic->value);
    $this->steel = Material::factory()->create(['code' => 'MAT-STEEL', 'latest_price' => 15001]);
    $this->wheel = Material::factory()->create(['code' => 'MAT-WHEEL', 'latest_price' => 40000]);
    $this->payload = [
        'code' => 'trl-001',
        'name' => 'Trolley Standard',
        'specification' => 'Steel frame',
        'standard_price' => 750000,
    ];
    $this->bomOf = fn (Product $product): array => $product->bomItems()->orderBy('id')->get()
        ->map(fn ($item): array => [$item->material_id, $item->quantity])
        ->all();
});

test('product pages and actions follow the product.* permissions per role', function (DefaultRole $role, bool $reads, bool $writes) {
    $user = User::factory()->create()->assignRole($role->value);
    $product = Product::factory()->create();
    $status = fn (bool $allowed): int => $allowed ? 200 : 403;

    $this->actingAs($user);

    $this->get(route('products.index'))->assertStatus($status($reads));
    $this->get(route('products.show', $product))->assertStatus($status($reads));
    $this->get(route('products.create'))->assertStatus($status($writes));
    $this->get(route('products.edit', $product))->assertStatus($status($writes));
    $this->post(route('products.store'), $this->payload)->assertStatus($writes ? 302 : 403);
    $this->put(route('products.update', $product), [...$this->payload, 'code' => 'TRL-002'])->assertStatus($writes ? 302 : 403);
    $this->patch(route('products.deactivate', $product))->assertStatus($writes ? 302 : 403);
    $this->delete(route('products.destroy', $product))->assertStatus($writes ? 302 : 403);
})->with([
    'super admin' => [DefaultRole::SuperAdmin, true, true],
    'ppic' => [DefaultRole::Ppic, true, true],
    'sales' => [DefaultRole::Sales, true, false],
    'finance' => [DefaultRole::Finance, true, false],
    'management' => [DefaultRole::Management, true, false],
]);

test('stores a product with its BOM and skips untouched rows', function () {
    $this->actingAs($this->ppic)
        ->post(route('products.store'), [...$this->payload, 'items' => [
            3 => ['material_id' => $this->steel->id, 'quantity' => '2.5', 'notes' => 'frame'],
            7 => ['material_id' => '', 'quantity' => '', 'notes' => ''],
            9 => ['material_id' => $this->wheel->id, 'quantity' => '4', 'notes' => ''],
        ]])
        ->assertSessionHasNoErrors();

    $product = Product::query()->sole();

    expect($product->code)->toBe('TRL-001')
        ->and(($this->bomOf)($product))->toBe([[$this->steel->id, '2.5000'], [$this->wheel->id, '4.0000']]);
});

test('updates product data and replaces the BOM', function () {
    $product = Product::factory()->withBom([$this->steel->id => '1'])->create();

    $this->actingAs($this->ppic)
        ->put(route('products.update', $product), [...$this->payload, 'items' => [
            ['material_id' => $this->wheel->id, 'quantity' => '2'],
        ]])
        ->assertRedirect(route('products.show', $product));

    expect($product->fresh()->name)->toBe('Trolley Standard')
        ->and(($this->bomOf)($product))->toBe([[$this->wheel->id, '2.0000']]);
});

test('removing every row empties the BOM', function () {
    $product = Product::factory()->withBom([$this->steel->id => '1'])->create();

    $this->actingAs($this->ppic)
        ->put(route('products.update', $product), $this->payload)
        ->assertSessionHasNoErrors();

    expect(($this->bomOf)($product))->toBe([]);
});

test('validates the product input', function (array $overrides, string $field) {
    $this->actingAs($this->ppic)
        ->post(route('products.store'), [...$this->payload, ...$overrides])
        ->assertSessionHasErrors($field);

    expect(Product::query()->count())->toBe(0);
})->with([
    'missing code' => [['code' => ''], 'code'],
    'missing name' => [['name' => ''], 'name'],
    'negative price' => [['standard_price' => -1], 'standard_price'],
    'fractional price' => [['standard_price' => '10.5'], 'standard_price'],
    'unknown material' => [['items' => [['material_id' => 999999, 'quantity' => '1']]], 'items.0.material_id'],
    'zero quantity' => [['items' => [['material_id' => 1, 'quantity' => '0']]], 'items.0.quantity'],
    'too many decimals' => [['items' => [['material_id' => 1, 'quantity' => '1.00001']]], 'items.0.quantity'],
]);

test('rejects a duplicate material and saves nothing', function () {
    $product = Product::factory()->withBom([$this->steel->id => '1'])->create(['name' => 'Original']);

    $this->actingAs($this->ppic)
        ->put(route('products.update', $product), [...$this->payload, 'items' => [
            ['material_id' => $this->wheel->id, 'quantity' => '1'],
            ['material_id' => $this->wheel->id, 'quantity' => '2'],
        ]])
        ->assertSessionHasErrors(['items.1.material_id' => 'Material tidak boleh duplikat dalam satu BOM.']);

    expect($product->fresh()->name)->toBe('Original')
        ->and(($this->bomOf)($product))->toBe([[$this->steel->id, '1.0000']]);
});

test('rejects an inactive material', function () {
    $inactive = Material::factory()->inactive()->create();

    $this->actingAs($this->ppic)
        ->post(route('products.store'), [...$this->payload, 'items' => [['material_id' => $inactive->id, 'quantity' => '1']]])
        ->assertSessionHasErrors(['items.0.material_id' => 'Material nonaktif tidak bisa dipakai di BOM.']);

    expect(Product::query()->count())->toBe(0);
});

test('the BOM editor only offers active materials', function () {
    Material::factory()->inactive()->create(['code' => 'MAT-OLD']);

    $this->actingAs($this->ppic)
        ->get(route('products.create'))
        ->assertSee('MAT-STEEL')
        ->assertDontSee('MAT-OLD');
});

test('the detail page shows line subtotals and the estimated cost per unit', function () {
    // 0.5 × 15001 = 7500.5, rounded half up to 7501; 4 × 40000 = 160000.
    $product = Product::factory()->withBom([$this->steel->id => '0.5', $this->wheel->id => '4'])->create();

    $this->actingAs($this->ppic)
        ->get(route('products.show', $product))
        ->assertSeeInOrder(['MAT-STEEL', '0,5', 'Rp 15.001', 'Rp 7.501', 'MAT-WHEEL', 'Rp 160.000', 'Estimasi HPP per unit', 'Rp 167.501'])
        ->assertDontSee('BOM belum diisi.');
});

test('the detail page warns when the BOM is empty', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->ppic)
        ->get(route('products.show', $product))
        ->assertSee('BOM belum diisi.');
});

test('toggles the active status and deletes an unused product with its BOM', function () {
    $product = Product::factory()->withBom([$this->steel->id => '1'])->create();

    $this->actingAs($this->ppic);

    $this->patch(route('products.deactivate', $product));
    expect($product->fresh()->is_active)->toBeFalse();

    $this->patch(route('products.activate', $product));
    expect($product->fresh()->is_active)->toBeTrue();

    $this->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));
    expect(Product::query()->count())->toBe(0);
});

test('shows a flash error when the product is still in use', function () {
    $product = Product::factory()->create();
    $this->mock(DeleteProduct::class)->shouldReceive('handle')->andThrow(RecordInUse::make());

    $this->actingAs($this->ppic)
        ->from(route('products.show', $product))
        ->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.show', $product))
        ->assertSessionHas('error', 'Data masih dipakai di dokumen lain, nonaktifkan saja.');
});

describe('a BOM with a material that was deactivated later', function () {
    beforeEach(function () {
        $this->product = Product::factory()->withBom([$this->steel->id => '2', $this->wheel->id => '4'])->create();
        $this->steel->update(['is_active' => false]);
    });

    test('keeps the inactive material selected on its own row only', function () {
        $content = $this->actingAs($this->ppic)->get(route('products.edit', $this->product))->assertOk()->getContent();
        $selectOf = function (string $index) use ($content): string {
            preg_match('/<select name="items\['.$index.'\]\[material_id\]".*?<\/select>/s', $content, $matches);

            return $matches[0];
        };

        expect($selectOf('0'))->toMatch('/value="'.$this->steel->id.'"\s+selected[^<]*>[^<]*MAT-STEEL[^<]*Nonaktif/s')
            ->and($selectOf('1'))->not->toContain('MAT-STEEL')
            ->and($selectOf('__INDEX__'))->toContain('MAT-WHEEL')->not->toContain('MAT-STEEL');
    });

    test('can still be saved, leaving the BOM unchanged', function () {
        $bomBefore = ($this->bomOf)($this->product);

        $this->actingAs($this->ppic)
            ->put(route('products.update', $this->product), [...$this->payload, 'name' => 'Renamed Trolley', 'items' => [
                ['material_id' => $this->steel->id, 'quantity' => '2'],
                ['material_id' => $this->wheel->id, 'quantity' => '4'],
            ]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('products.show', $this->product));

        expect($this->product->fresh()->name)->toBe('Renamed Trolley')
            ->and(($this->bomOf)($this->product))->toBe($bomBefore);
    });

    test('shows a warning on the detail page and the edit form', function () {
        $this->actingAs($this->ppic);

        $this->get(route('products.show', $this->product))->assertSee('BOM berisi material nonaktif.');
        $this->get(route('products.edit', $this->product))->assertSee('BOM berisi material nonaktif.');
    });
});

test('no inactive material warning is shown when every BOM material is active', function () {
    $product = Product::factory()->withBom([$this->steel->id => '1'])->create();

    $this->actingAs($this->ppic);

    $this->get(route('products.show', $product))->assertDontSee('BOM berisi material nonaktif.');
    $this->get(route('products.edit', $product))->assertDontSee('BOM berisi material nonaktif.');
});

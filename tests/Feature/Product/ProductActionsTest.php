<?php

use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Actions\CreateProduct;
use App\Domains\Product\Actions\DeleteProduct;
use App\Domains\Product\Actions\SyncProductBom;
use App\Domains\Product\Actions\UpdateProduct;
use App\Domains\Product\Models\Product;
use App\Domains\Product\Models\ProductBomItem;
use App\Models\User;
use Database\Seeders\MasterDataDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * @param  list<array<string, mixed>>  $items
 * @return array<string, string>
 */
function bomValidationErrors(Product $product, array $items): array
{
    try {
        app(SyncProductBom::class)->handle($product, $items);
    } catch (ValidationException $exception) {
        return array_map(fn (array $messages): string => $messages[0], $exception->errors());
    }

    return [];
}

test('a product can be created without a BOM', function () {
    $product = app(CreateProduct::class)->handle(['code' => 'trl-std-01', 'name' => 'Standard trolley', 'standard_price' => 2750000]);

    expect($product->fresh())->code->toBe('TRL-STD-01')->standard_price->toBe(2750000)
        ->and($product->bomItems()->count())->toBe(0);
});

test('a product can be created with its BOM in one call', function () {
    $material = Material::factory()->create();

    $product = app(CreateProduct::class)->handle(
        ['code' => 'TRL-01', 'name' => 'Trolley', 'standard_price' => 1000000],
        [['material_id' => $material->id, 'quantity' => '2.5']],
    );

    expect($product->bomItems()->sole())->material_id->toBe($material->id)->quantity->toBe('2.5000');
});

test('the product code must be unique', function () {
    Product::factory()->create(['code' => 'TRL-01']);

    app(UpdateProduct::class)->handle(Product::factory()->create(), ['code' => 'trl-01']);
})->throws(ValidationException::class);

test('syncing replaces the whole BOM', function () {
    [$pipe, $wheel, $bolt] = Material::factory()->count(3)->create()->all();
    $product = Product::factory()->withBom([$pipe->id => '4', $wheel->id => '4'])->create();

    app(SyncProductBom::class)->handle($product, [
        ['material_id' => $wheel->id, 'quantity' => '2', 'notes' => 'Swivel'],
        ['material_id' => $bolt->id, 'quantity' => '16'],
    ]);

    expect($product->bomItems()->orderBy('material_id')->get(['material_id', 'quantity', 'notes'])->toArray())->toBe([
        ['material_id' => $wheel->id, 'quantity' => '2.0000', 'notes' => 'Swivel'],
        ['material_id' => $bolt->id, 'quantity' => '16.0000', 'notes' => null],
    ]);
});

test('BOM rules are validated per line', function () {
    $active = Material::factory()->create();
    $inactive = Material::factory()->inactive()->create();
    $product = Product::factory()->create();

    $errors = bomValidationErrors($product, [
        ['material_id' => $active->id, 'quantity' => '1'],
        ['material_id' => $active->id, 'quantity' => '1'],
        ['material_id' => $inactive->id, 'quantity' => '1'],
        ['material_id' => 999999, 'quantity' => '1'],
    ]);

    expect($errors)->toBe([
        'items.1.material_id' => __('A material may only appear once in a BOM.'),
        'items.2.material_id' => __('An inactive material cannot be used in a BOM.'),
        'items.3.material_id' => __('The material was not found.'),
    ])->and($product->bomItems()->count())->toBe(0);
});

test('an inactive material already in the BOM can be kept and its line edited', function (string $quantity, ?string $notes) {
    $material = Material::factory()->create();
    $product = Product::factory()->withBom([$material->id => '3'])->create();
    $material->update(['is_active' => false]);

    app(SyncProductBom::class)->handle($product, [['material_id' => $material->id, 'quantity' => $quantity, 'notes' => $notes]]);

    expect($product->bomItems()->sole())->quantity->toBe(number_format((float) $quantity, 4, '.', ''))->notes->toBe($notes);
})->with([
    'unchanged' => ['3', null],
    'new quantity and notes' => ['5', 'Reinforced'],
]);

test('an inactive material cannot be added to an existing BOM', function () {
    $current = Material::factory()->create();
    $inactive = Material::factory()->inactive()->create();
    $product = Product::factory()->withBom([$current->id => '1'])->create();

    $errors = bomValidationErrors($product, [
        ['material_id' => $current->id, 'quantity' => '1'],
        ['material_id' => $inactive->id, 'quantity' => '1'],
    ]);

    expect($errors)->toBe(['items.1.material_id' => __('An inactive material cannot be used in a BOM.')])
        ->and($product->bomItems()->count())->toBe(1);
});

test('the BOM quantity must be greater than zero with at most four decimals', function (string $quantity) {
    $product = Product::factory()->create();

    expect(bomValidationErrors($product, [['material_id' => Material::factory()->create()->id, 'quantity' => $quantity]]))
        ->toHaveKey('items.0.quantity');
})->with(['zero' => '0', 'negative' => '-1', 'five decimals' => '0.00001', 'not a number' => 'abc', 'too many digits' => '12345678901']);

test('a failed sync keeps the previous BOM', function () {
    $material = Material::factory()->create();
    $product = Product::factory()->withBom([$material->id => '3'])->create();

    bomValidationErrors($product, [['material_id' => $material->id, 'quantity' => '0']]);

    expect($product->bomItems()->sole()->quantity)->toBe('3.0000');
});

test('BOM changes are written to the audit log with the old and new BOM', function () {
    $material = Material::factory()->create(['code' => 'MAT-001']);
    $product = Product::factory()->withBom([$material->id => '1'])->create();
    $actor = User::factory()->create();

    app(SyncProductBom::class)->handle($product, [['material_id' => $material->id, 'quantity' => '2']], $actor);

    $activity = Activity::query()->inLog('audit')->forEvent('bom_updated')->sole();
    expect($activity->causer->is($actor))->toBeTrue()
        ->and($activity->attribute_changes->all())->toEqual([
            'old' => ['bom' => [['material_id' => $material->id, 'material_code' => 'MAT-001', 'quantity' => '1.0000', 'notes' => null]]],
            'attributes' => ['bom' => [['material_id' => $material->id, 'material_code' => 'MAT-001', 'quantity' => '2.0000', 'notes' => null]]],
        ]);
});

test('an unchanged BOM does not add an audit entry', function () {
    $material = Material::factory()->create();
    $product = Product::factory()->withBom([$material->id => '1'])->create();

    app(SyncProductBom::class)->handle($product, [['material_id' => $material->id, 'quantity' => '1.0']]);

    expect(Activity::query()->forEvent('bom_updated')->count())->toBe(0);
});

test('deleting a product cascades to its BOM', function () {
    $product = Product::factory()->withBom()->create();

    app(DeleteProduct::class)->handle($product);

    expect(Product::query()->count())->toBe(0)
        ->and(ProductBomItem::query()->count())->toBe(0)
        ->and(Material::query()->count())->toBe(2);
});

test('bomWithLatestPrices returns each line with the current material price', function () {
    $pipe = Material::factory()->create(['code' => 'MAT-001', 'name' => 'Iron pipe', 'unit' => 'batang', 'latest_price' => 85000]);
    $wheel = Material::factory()->create(['code' => 'MAT-002', 'name' => 'Wheel', 'unit' => 'pcs', 'latest_price' => 65000]);
    $product = Product::factory()->withBom([$pipe->id => '4', $wheel->id => '2.5'])->create();
    $wheel->forceFill(['latest_price' => 70000])->save();

    $lines = $product->bomWithLatestPrices()
        ->map(fn ($line): array => [$line->material_id, $line->code, $line->name, $line->unit->value, $line->quantity, $line->latest_price])
        ->all();

    expect($lines)->toBe([
        [$pipe->id, 'MAT-001', 'Iron pipe', 'batang', '4.0000', 85000],
        [$wheel->id, 'MAT-002', 'Wheel', 'pcs', '2.5000', 70000],
    ]);
});

test('the demo seeder creates customers, materials and products with BOM and can be re-run', function () {
    $this->seed(MasterDataDemoSeeder::class);
    $this->seed(MasterDataDemoSeeder::class);

    expect(Customer::query()->count())->toBe(3)
        ->and(Material::query()->count())->toBe(10)
        ->and(Product::query()->count())->toBe(2)
        ->and(Product::query()->withCount('bomItems')->get()->every(fn (Product $product): bool => $product->bom_items_count > 0))->toBeTrue();
});

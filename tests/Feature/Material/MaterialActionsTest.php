<?php

use App\Domains\Material\Actions\CreateMaterial;
use App\Domains\Material\Actions\DeleteMaterial;
use App\Domains\Material\Actions\UpdateMaterial;
use App\Domains\Material\Actions\UpdateMaterialPrice;
use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Material\Models\MaterialPriceHistory;
use App\Domains\Product\Models\Product;
use App\Domains\Shared\Exceptions\RecordInUse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Audit/AuditAssertions.php';

uses(RefreshDatabase::class);

function createMaterialThroughAction(int $price = 85000, ?User $actor = null): Material
{
    return app(CreateMaterial::class)->handle([
        'code' => 'mat-001',
        'name' => 'Iron pipe',
        'unit' => MaterialUnit::Bar,
        'stock' => '12.5',
        'latest_price' => $price,
    ], $actor);
}

test('create records an initial price history row', function () {
    $actor = User::factory()->create();

    $material = createMaterialThroughAction(85000, $actor);

    $history = $material->priceHistories()->sole();
    expect($material->fresh())->code->toBe('MAT-001')->latest_price->toBe(85000)->stock->toBe('12.5000')
        ->and($history)->old_price->toBeNull()->new_price->toBe(85000)->source->toBe(PriceChangeSource::Initial)
        ->and($history->changedBy->is($actor))->toBeTrue();
});

test('a manual price change updates the latest price and records the old and new price', function () {
    $material = createMaterialThroughAction(85000);

    app(UpdateMaterialPrice::class)->handle($material, '90000', PriceChangeSource::Manual);

    $history = $material->priceHistories()->latest('id')->first();
    expect($material->fresh()->latest_price)->toBe(90000)
        ->and($history)->old_price->toBe(85000)->new_price->toBe(90000)->source->toBe(PriceChangeSource::Manual);
});

test('the same price does not add a history row', function () {
    $material = createMaterialThroughAction(85000);

    app(UpdateMaterialPrice::class)->handle($material, 85000, PriceChangeSource::Manual);

    expect($material->priceHistories()->count())->toBe(1);
});

test('a stale instance records the old price from the database', function () {
    $material = createMaterialThroughAction(85000);
    $staleMaterial = Material::query()->findOrFail($material->id);
    app(UpdateMaterialPrice::class)->handle($material, 90000, PriceChangeSource::Manual);

    $result = app(UpdateMaterialPrice::class)->handle($staleMaterial, 95000, PriceChangeSource::Manual);

    expect($material->priceHistories()->latest('id')->first())->old_price->toBe(90000)->new_price->toBe(95000)
        ->and($result)->toBe($staleMaterial)
        ->and($staleMaterial->latest_price)->toBe(95000)
        ->and($staleMaterial->isDirty())->toBeFalse();
});

test('a stale instance can restore the price it still holds', function () {
    $material = createMaterialThroughAction(85000);
    $staleMaterial = Material::query()->findOrFail($material->id);
    app(UpdateMaterialPrice::class)->handle($material, 90000, PriceChangeSource::Manual);

    app(UpdateMaterialPrice::class)->handle($staleMaterial, 85000, PriceChangeSource::Manual);

    expect($material->fresh()->latest_price)->toBe(85000)
        ->and($material->priceHistories()->count())->toBe(3);
});

test('a price change keeps a reference to its source document', function () {
    $material = createMaterialThroughAction(85000);
    $sourceDocument = Product::factory()->create();

    app(UpdateMaterialPrice::class)->handle($material, 95000, PriceChangeSource::PurchaseOrder, $sourceDocument);

    $history = $material->priceHistories()->latest('id')->first();
    expect($history->reference->is($sourceDocument))->toBeTrue();
});

test('a negative price is rejected', function () {
    app(UpdateMaterialPrice::class)->handle(createMaterialThroughAction(), -1, PriceChangeSource::Manual);
})->throws(ValidationException::class);

test('updating a material never changes its price', function () {
    $material = createMaterialThroughAction(85000);

    app(UpdateMaterial::class)->handle($material, ['name' => 'Galvanized pipe', 'latest_price' => 1]);

    expect($material->fresh())->name->toBe('Galvanized pipe')->latest_price->toBe(85000)
        ->and(MaterialPriceHistory::query()->count())->toBe(1);
});

test('the code must be unique', function () {
    Material::factory()->create(['code' => 'MAT-001']);

    createMaterialThroughAction();
})->throws(ValidationException::class);

test('a material used in a product BOM cannot be deleted', function () {
    $material = Material::factory()->create();
    Product::factory()->withBom([$material->id => '2'])->create();

    expect(fn () => app(DeleteMaterial::class)->handle($material))
        ->toThrow(RecordInUse::class, __(RecordInUse::MESSAGE));

    expect($material->fresh())->not->toBeNull();
});

test('an unused material is deleted together with its price history', function () {
    $material = createMaterialThroughAction();

    app(DeleteMaterial::class)->handle($material);

    expect(Material::query()->count())->toBe(0)
        ->and(MaterialPriceHistory::query()->count())->toBe(0);
});

test('material changes including the price are written to the audit log', function () {
    $material = createMaterialThroughAction(85000);

    app(UpdateMaterialPrice::class)->handle($material, 90000, PriceChangeSource::Manual);

    $activity = Activity::query()->inLog('audit')->forEvent('updated')->sole();
    expect($activity->attribute_changes->all())->toEqual(['attributes' => ['latest_price' => 90000], 'old' => ['latest_price' => 85000]]);
});

test('unit labels are translated', function () {
    app()->setLocale('id');

    expect(MaterialUnit::Bar->label())->toBe('Batang')
        ->and(PriceChangeSource::Initial->label())->toBe('Harga awal');
});

test('H1 a manual price change is audited with old and new price, the user and the time, and keeps a history row', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $material = createMaterialThroughAction(85000, $user);

    app(UpdateMaterialPrice::class)->handle($material, 90000, PriceChangeSource::Manual, null, $user);

    expectAuditTrail(auditEntry($material, 'updated'), $user, ['latest_price' => 85000], ['latest_price' => 90000]);

    $history = MaterialPriceHistory::query()->latest('id')->firstOrFail();
    expect($history)->old_price->toBe(85000)->new_price->toBe(90000)->changed_by->toBe($user->id)->source->toBe(PriceChangeSource::Manual)
        ->and($history->changed_at)->not->toBeNull();
});

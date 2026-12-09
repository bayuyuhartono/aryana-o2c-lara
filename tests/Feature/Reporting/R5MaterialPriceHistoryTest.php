<?php

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Material\Enums\PriceChangeSource;
use App\Domains\Material\Models\Material;
use App\Domains\Material\Models\MaterialPriceHistory;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Reporting\Reports\R5\MaterialPriceHistoryReport;
use App\Domains\Reporting\Support\DateRange;
use App\Domains\Reporting\Support\ReportCriteria;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
    $this->seed(RoleSeeder::class);
});

function r5Change(Material $material, ?int $old, int $new, string $at, PriceChangeSource $source = PriceChangeSource::Manual, ?PurchaseOrder $order = null, ?User $user = null): MaterialPriceHistory
{
    return MaterialPriceHistory::query()->create([
        'material_id' => $material->id,
        'old_price' => $old,
        'new_price' => $new,
        'source' => $source,
        'source_type' => $order?->getMorphClass(),
        'source_id' => $order?->id,
        'changed_by' => $user?->id,
        'changed_at' => $at,
    ]);
}

function r5Rows(?int $materialId = null, string $from = '2026-03-01', string $to = '2026-03-31'): array
{
    return iterator_to_array((new MaterialPriceHistoryReport)->rows(new ReportCriteria(
        range: new DateRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to)),
        materialId: $materialId,
    )), false);
}

test('R5 lists old price, new price, difference, source and user for each change', function () {
    $material = Material::factory()->create(['code' => 'STL', 'name' => 'Steel']);
    $user = User::factory()->create(['name' => 'Budi']);
    r5Change($material, 10_000, 12_500, '2026-03-10 09:00:00', user: $user);
    r5Change($material, 12_500, 11_000, '2026-03-11 09:00:00');

    $rows = r5Rows();

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['material' => 'STL – Steel', 'old_price' => 10_000, 'new_price' => 12_500, 'difference' => 2_500, 'source' => 'Ubah manual', 'changed_by' => 'Budi'])
        ->and($rows[1])->toMatchArray(['difference' => -1_500, 'changed_by' => null]);
});

test('R5 shows the purchase order number for PO sourced changes and a dash difference for the first price', function () {
    $material = Material::factory()->create();
    $order = PurchaseOrder::factory()->issued()->create(['number' => 'PO-R5/0001']);
    r5Change($material, 9_000, 9_900, '2026-03-10 10:00:00', PriceChangeSource::PurchaseOrder, $order);
    r5Change($material, null, 9_000, '2026-03-09 10:00:00', PriceChangeSource::Initial);

    $rows = r5Rows();

    expect($rows[0])->toMatchArray(['old_price' => null, 'new_price' => 9_000, 'difference' => null])
        ->and($rows[1]['source'])->toContain('PO-R5/0001');
});

test('R5 period is inclusive of the whole last day and the material filter works', function () {
    $steel = Material::factory()->create();
    $paint = Material::factory()->create();

    foreach (['2026-02-28 23:59:59', '2026-03-01 00:00:00', '2026-03-31 23:59:59', '2026-04-01 00:00:00'] as $at) {
        r5Change($steel, 1, 2, $at);
    }
    r5Change($paint, 1, 2, '2026-03-15 08:00:00');

    expect(r5Rows())->toHaveCount(3)
        ->and(r5Rows($steel->id))->toHaveCount(2)
        ->and(r5Rows($paint->id))->toHaveCount(1);
});

test('R5 page renders Indonesian dates and rupiah, has no totals and no year-over-year option', function () {
    $material = Material::factory()->create(['code' => 'STL', 'name' => 'Steel']);
    r5Change($material, 10_000, 12_500, '2026-03-10 09:00:00');

    $this->actingAs(User::factory()->create()->assignRole(DefaultRole::Ppic->value))
        ->get(route('reports.show', ['key' => 'material-price-history', 'from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertOk()
        ->assertSee('10/03/2026')
        ->assertSee('Rp 12.500')
        ->assertSee('Rp 2.500')
        ->assertDontSee('Bandingkan dengan tahun lalu');
});

test('R5 rejects an unknown material and runs a bounded number of queries', function () {
    $material = Material::factory()->create();
    foreach (range(1, 6) as $day) {
        r5Change($material, 1, 2, '2026-03-0'.$day.' 08:00:00');
    }
    $user = User::factory()->create()->assignRole(DefaultRole::Ppic->value);

    $this->actingAs($user)->get(route('reports.show', ['key' => 'material-price-history', 'material_id' => 999999]))
        ->assertSessionHasErrors('material_id');

    DB::enableQueryLog();
    $this->get(route('reports.show', ['key' => 'material-price-history', 'from' => '2026-03-01', 'to' => '2026-03-31']))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);
});

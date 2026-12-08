<?php

use App\Domains\Shared\Actions\FindEffectiveTaxRate;
use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Exceptions\TaxRateNotFound;
use App\Domains\Shared\Models\TaxRate;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('memakai tarif dengan tanggal berlaku terbaru yang tidak melewati tanggal dokumen', function (string $documentDate, string $expectedRate) {
    TaxRate::factory()->vat('11.00')->create(['effective_from' => '2025-01-01']);
    TaxRate::factory()->vat('12.00')->create(['effective_from' => '2027-01-01']);

    $taxRate = app(FindEffectiveTaxRate::class)->handle(TaxType::Vat, Carbon::parse($documentDate));

    expect($taxRate->rate)->toBe($expectedRate);
})->with([
    'sebelum perubahan' => ['2026-12-31', '11.00'],
    'tepat di tanggal berlaku baru' => ['2027-01-01', '12.00'],
    'setelah perubahan' => ['2027-03-15', '12.00'],
]);

test('tarif dicari per jenis pajak', function () {
    TaxRate::factory()->vat('11.00')->create(['effective_from' => '2025-01-01']);
    TaxRate::factory()->incomeTax23('2.00')->create(['effective_from' => '2025-01-01']);

    $taxRate = app(FindEffectiveTaxRate::class)->handle(TaxType::IncomeTax23, Carbon::parse('2026-12-09'));

    expect($taxRate->tax_type)->toBe(TaxType::IncomeTax23)
        ->and($taxRate->rate)->toBe('2.00');
});

test('gagal kalau belum ada tarif yang berlaku pada tanggal dokumen', function () {
    TaxRate::factory()->vat()->create(['effective_from' => '2027-01-01']);

    app(FindEffectiveTaxRate::class)->handle(TaxType::Vat, Carbon::parse('2026-12-31'));
})->throws(TaxRateNotFound::class);

test('seeder mengisi tarif awal PPN 11% dan PPh 23 2%', function () {
    $this->seed(TaxRateSeeder::class);
    $findEffectiveTaxRate = app(FindEffectiveTaxRate::class);
    $documentDate = Carbon::parse('2026-12-09');

    expect($findEffectiveTaxRate->handle(TaxType::Vat, $documentDate)->percentage()->toString())->toBe('11')
        ->and($findEffectiveTaxRate->handle(TaxType::IncomeTax23, $documentDate)->percentage()->toString())->toBe('2');
});

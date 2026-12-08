<?php

use App\Domains\Shared\Actions\FindEffectiveTaxRate;
use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Exceptions\TaxRateNotFound;
use App\Domains\Shared\Models\TaxRate;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('uses the latest effective rate that does not exceed the document date', function (string $documentDate, string $expectedRate) {
    TaxRate::factory()->vat('11.00')->create(['effective_from' => '2025-01-01']);
    TaxRate::factory()->vat('12.00')->create(['effective_from' => '2027-01-01']);

    $taxRate = app(FindEffectiveTaxRate::class)->handle(TaxType::Vat, Carbon::parse($documentDate));

    expect($taxRate->rate)->toBe($expectedRate);
})->with([
    'before the change' => ['2026-12-31', '11.00'],
    'on the new effective date' => ['2027-01-01', '12.00'],
    'after the change' => ['2027-03-15', '12.00'],
]);

test('rates are looked up per tax type', function () {
    TaxRate::factory()->vat('11.00')->create(['effective_from' => '2025-01-01']);
    TaxRate::factory()->incomeTax23('2.00')->create(['effective_from' => '2025-01-01']);

    $taxRate = app(FindEffectiveTaxRate::class)->handle(TaxType::IncomeTax23, Carbon::parse('2026-12-09'));

    expect($taxRate->tax_type)->toBe(TaxType::IncomeTax23)
        ->and($taxRate->rate)->toBe('2.00');
});

test('fails when no rate is effective on the document date', function () {
    TaxRate::factory()->vat()->create(['effective_from' => '2027-01-01']);

    app(FindEffectiveTaxRate::class)->handle(TaxType::Vat, Carbon::parse('2026-12-31'));
})->throws(TaxRateNotFound::class);

test('the seeder sets the initial 11% VAT and 2% income tax art. 23 rates', function () {
    $this->seed(TaxRateSeeder::class);
    $findEffectiveTaxRate = app(FindEffectiveTaxRate::class);
    $documentDate = Carbon::parse('2026-12-09');

    expect($findEffectiveTaxRate->handle(TaxType::Vat, $documentDate)->percentage()->toString())->toBe('11')
        ->and($findEffectiveTaxRate->handle(TaxType::IncomeTax23, $documentDate)->percentage()->toString())->toBe('2');
});

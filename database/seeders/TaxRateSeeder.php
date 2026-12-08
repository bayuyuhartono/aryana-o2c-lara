<?php

namespace Database\Seeders;

use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Models\TaxRate;
use Illuminate\Database\Seeder;

/**
 * Tarif awal (keputusan #4): PPN 11% dan PPh 23 2%. Nilai awal masih perlu dikonfirmasi Finance klien.
 */
class TaxRateSeeder extends Seeder
{
    public const string INITIAL_EFFECTIVE_FROM = '2025-01-01';

    public function run(): void
    {
        $initialRates = [
            TaxType::Vat->value => '11.00',
            TaxType::IncomeTax23->value => '2.00',
        ];

        foreach ($initialRates as $taxType => $rate) {
            TaxRate::query()->firstOrCreate(
                ['tax_type' => $taxType, 'effective_from' => self::INITIAL_EFFECTIVE_FROM],
                ['rate' => $rate],
            );
        }
    }
}

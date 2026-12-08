<?php

namespace Database\Seeders;

use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Models\TaxRate;
use Illuminate\Database\Seeder;

/**
 * Initial rates (decision #4): VAT 11% and income tax art. 23 2%. Still to be confirmed by the client's finance team.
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
            $alreadySeeded = TaxRate::query()
                ->where('tax_type', $taxType)
                ->whereDate('effective_from', self::INITIAL_EFFECTIVE_FROM)
                ->exists();

            if (! $alreadySeeded) {
                TaxRate::query()->create([
                    'tax_type' => $taxType,
                    'effective_from' => self::INITIAL_EFFECTIVE_FROM,
                    'rate' => $rate,
                ]);
            }
        }
    }
}

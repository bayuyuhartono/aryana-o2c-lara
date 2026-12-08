<?php

namespace App\Domains\Shared\Actions;

use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Exceptions\TaxRateNotFound;
use App\Domains\Shared\Models\TaxRate;
use Carbon\CarbonInterface;

/**
 * Cari tarif pajak yang berlaku pada tanggal dokumen: baris dengan effective_from terbaru yang <= tanggal itu.
 */
class FindEffectiveTaxRate
{
    /**
     * @throws TaxRateNotFound
     */
    public function handle(TaxType $taxType, CarbonInterface $date): TaxRate
    {
        return TaxRate::query()
            ->where('tax_type', $taxType)
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->latest('effective_from')
            ->first()
            ?? throw TaxRateNotFound::for($taxType, $date);
    }
}

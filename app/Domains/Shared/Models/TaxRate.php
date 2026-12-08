<?php

namespace App\Domains\Shared\Models;

use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Support\Percentage;
use Database\Factories\Shared\TaxRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Tarif pajak dengan tanggal berlaku. Tarif dipakai mulai effective_from sampai ada baris
 * lebih baru untuk tax_type yang sama. Dokumen menyimpan snapshot tarifnya sendiri.
 *
 * @property TaxType $tax_type
 * @property string $rate
 * @property Carbon $effective_from
 */
#[Fillable(['tax_type', 'rate', 'effective_from'])]
#[UseFactory(TaxRateFactory::class)]
class TaxRate extends Model
{
    /** @use HasFactory<TaxRateFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tax_type' => TaxType::class,
            'rate' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    public function percentage(): Percentage
    {
        return Percentage::of($this->rate);
    }
}

<?php

namespace App\Domains\Shared\Models;

use App\Domains\Shared\Enums\DocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Nomor urut terakhir per jenis dokumen per bulan. Hanya diubah lewat GenerateDocumentNumber.
 *
 * @property DocumentType $document_type
 * @property int $year
 * @property int $month
 * @property int $last_number
 */
#[Fillable(['document_type', 'year', 'month', 'last_number'])]
class DocumentCounter extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'year' => 'integer',
            'month' => 'integer',
            'last_number' => 'integer',
        ];
    }
}

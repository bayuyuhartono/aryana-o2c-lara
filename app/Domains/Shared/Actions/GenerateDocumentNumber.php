<?php

namespace App\Domains\Shared\Actions;

use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Models\DocumentCounter;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Ambil nomor dokumen berikutnya: KODE-ACM/YYYY/MM/XXX.
 *
 * - Counter per jenis dokumen + tahun + bulan dari TANGGAL DOKUMEN (bukan tanggal input).
 * - Baris counter dikunci (lockForUpdate) di dalam transaksi, jadi dua issue bersamaan tidak dapat nomor sama.
 * - Panggil saat dokumen di-issue, bukan saat Draft. Nomor tidak pernah dipakai ulang; void membuat nomor bolong.
 * - Sebaiknya dipanggil di dalam transaksi issue dokumen, supaya nomor ikut rollback kalau issue gagal.
 */
class GenerateDocumentNumber
{
    public const string COMPANY_SUFFIX = 'ACM';

    public function handle(DocumentType $documentType, CarbonInterface $documentDate): string
    {
        $year = $documentDate->year;
        $month = $documentDate->month;

        $number = DB::transaction(function () use ($documentType, $year, $month): int {
            $now = now();

            DocumentCounter::query()->insertOrIgnore([
                'document_type' => $documentType->value,
                'year' => $year,
                'month' => $month,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $counter = DocumentCounter::query()
                ->where('document_type', $documentType)
                ->where('year', $year)
                ->where('month', $month)
                ->lockForUpdate()
                ->firstOrFail();

            $counter->increment('last_number');

            return $counter->last_number;
        });

        return sprintf(
            '%s-%s/%04d/%02d/%03d',
            $documentType->value,
            self::COMPANY_SUFFIX,
            $year,
            $month,
            $number,
        );
    }
}

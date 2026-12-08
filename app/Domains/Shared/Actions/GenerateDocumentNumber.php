<?php

namespace App\Domains\Shared\Actions;

use App\Domains\Shared\Enums\DocumentType;
use App\Domains\Shared\Models\DocumentCounter;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Take the next document number: CODE-ACM/YYYY/MM/XXX.
 *
 * - One counter per document type + year + month of the DOCUMENT DATE (not the entry date).
 * - The counter row is locked (lockForUpdate) inside a transaction, so concurrent issues never get the same number.
 * - Call it when a document is issued, not while it is a draft. Numbers are never reused; voiding leaves a gap.
 * - Prefer calling it inside the issuing transaction so the number rolls back if issuing fails.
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

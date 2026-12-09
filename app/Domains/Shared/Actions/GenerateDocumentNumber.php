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
 * - The counter row is locked by a single upsert inside a transaction, so concurrent issues never get the same number.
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

            // One atomic upsert takes and holds the counter row lock. A separate insert-or-ignore followed by
            // SELECT ... FOR UPDATE deadlocks when several issues start the same month's counter together.
            // The read afterwards is a locking read of a row this transaction already holds, so it sees the latest value.
            DB::statement(
                'INSERT INTO document_counters (document_type, year, month, last_number, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?) ON DUPLICATE KEY UPDATE last_number = last_number + 1, updated_at = VALUES(updated_at)',
                [$documentType->value, $year, $month, $now, $now],
            );

            return (int) DocumentCounter::query()
                ->where('document_type', $documentType)
                ->where('year', $year)
                ->where('month', $month)
                ->lockForUpdate()
                ->value('last_number');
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

<?php

namespace App\Domains\Reporting\Reports\Contracts;

use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Reports\ReportSummary;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * A report is read-only. Rows are associative arrays keyed by column key; rupiah and integer values are
 * plain ints (summed in the database), percent values are floats in percentage points (12.5 = 12.5%),
 * date values are Y-m-d strings or Carbon instances, and null is shown as a dash.
 *
 * Extend AbstractQueryReport instead of implementing this directly when the report is one query.
 */
interface Report
{
    /**
     * URL key, e.g. "outstanding-po".
     */
    public function key(): string;

    public function title(): string;

    public function group(): ReportGroup;

    /**
     * Filters this report uses; filters that are not listed are ignored.
     *
     * @return list<ReportFilter>
     */
    public function filters(): array;

    /**
     * Choices for a select filter (Status, GroupBy, PaymentMethod, TaxType) as value => label. Empty for other filters.
     *
     * @return array<string, string>
     */
    public function filterOptions(ReportFilter $filter): array;

    /**
     * Year-over-year comparison applies to totals only, never to rows.
     */
    public function supportsYearOverYear(): bool;

    /**
     * @return list<ReportColumn>
     */
    public function columns(): array;

    /**
     * Every row, for export. Must not load the whole result set into memory.
     *
     * @return iterable<array<string, mixed>>
     */
    public function rows(ReportCriteria $criteria): iterable;

    /**
     * One page of rows for the screen.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(ReportCriteria $criteria, int $perPage = 50): LengthAwarePaginator;

    /**
     * Total row keyed by column key, or an empty array when the report has none. For reports that support
     * year-over-year, the numeric values are what gets compared.
     *
     * @return array<string, int|float|null>
     */
    public function totals(ReportCriteria $criteria): array;

    /**
     * Extra blocks shown under the total row on screen and in both exports; empty for most reports.
     *
     * @return list<ReportSummary>
     */
    public function summaries(ReportCriteria $criteria): array;

    /**
     * Download file name without extension; most reports use "{key}_{from}_{to}", snapshot reports their own date.
     */
    public function exportFileName(ReportCriteria $criteria): string;

    /**
     * Optional explanatory note shown above the table and in exports.
     */
    public function note(): ?string;
}

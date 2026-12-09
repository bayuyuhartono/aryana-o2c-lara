<?php

namespace App\Domains\Reporting\Reports;

use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Reports\Contracts\Report;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;

/**
 * Base for reports built from one aggregate query. Subclasses supply the query (with a deterministic
 * ORDER BY) and map each database row to an array keyed by column key.
 */
abstract class AbstractQueryReport implements Report
{
    abstract protected function query(ReportCriteria $criteria): Builder;

    /**
     * @return array<string, mixed>
     */
    abstract protected function transform(object $row): array;

    public function filterOptions(ReportFilter $filter): array
    {
        return [];
    }

    public function supportsYearOverYear(): bool
    {
        return false;
    }

    public function totals(ReportCriteria $criteria): array
    {
        return [];
    }

    public function summaries(ReportCriteria $criteria): array
    {
        return [];
    }

    public function exportFileName(ReportCriteria $criteria): string
    {
        return $this->key().'_'.$criteria->range->from->toDateString().'_'.$criteria->range->to->toDateString();
    }

    public function note(): ?string
    {
        return null;
    }

    public function rows(ReportCriteria $criteria): iterable
    {
        foreach ($this->query($criteria)->cursor() as $row) {
            yield $this->transform($row);
        }
    }

    public function paginate(ReportCriteria $criteria, int $perPage = 50): LengthAwarePaginator
    {
        return $this->query($criteria)->paginate($perPage)->through(fn (object $row): array => $this->transform($row));
    }
}

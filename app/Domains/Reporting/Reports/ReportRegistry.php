<?php

namespace App\Domains\Reporting\Reports;

use App\Domains\Reporting\Reports\Contracts\Report;
use Illuminate\Support\Collection;

class ReportRegistry
{
    /**
     * @var array<string, Report>
     */
    private array $reports = [];

    /**
     * @param  iterable<Report>  $reports
     */
    public function __construct(iterable $reports)
    {
        foreach ($reports as $report) {
            $this->reports[$report->key()] = $report;
        }
    }

    public function find(string $key): ?Report
    {
        return $this->reports[$key] ?? null;
    }

    /**
     * @return Collection<string, Report>
     */
    public function all(): Collection
    {
        return collect($this->reports);
    }
}

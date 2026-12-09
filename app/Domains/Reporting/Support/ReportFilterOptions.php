<?php

namespace App\Domains\Reporting\Support;

use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Reports\Contracts\Report;

/**
 * Choices for the filter form: master-data lookups (id => name) and the report's own select options.
 */
class ReportFilterOptions
{
    /**
     * @return array<int|string, string>
     */
    public function for(Report $report, ReportFilter $filter): array
    {
        return match ($filter) {
            ReportFilter::Customer => Customer::query()->orderBy('company_name')->pluck('company_name', 'id')->all(),
            ReportFilter::Product => Product::query()->orderBy('name')->pluck('name', 'id')->all(),
            ReportFilter::Material => Material::query()->orderBy('name')->pluck('name', 'id')->all(),
            default => $report->filterOptions($filter),
        };
    }

    /**
     * Human-readable filter lines for the report header in exports, e.g. "Customer: PT Maju".
     *
     * @return list<string>
     */
    public function summary(Report $report, ReportCriteria $criteria): array
    {
        $lines = [];

        foreach ($report->filters() as $filter) {
            $value = match ($filter) {
                ReportFilter::DateRange => $criteria->range->from->format('d/m/Y').' – '.$criteria->range->to->format('d/m/Y'),
                ReportFilter::Customer => $criteria->customerId ? Customer::query()->whereKey($criteria->customerId)->value('company_name') : null,
                ReportFilter::Product => $criteria->productId ? Product::query()->whereKey($criteria->productId)->value('name') : null,
                ReportFilter::Material => $criteria->materialId ? Material::query()->whereKey($criteria->materialId)->value('name') : null,
                ReportFilter::Status => $criteria->status === null ? null : ($report->filterOptions($filter)[$criteria->status] ?? null),
                ReportFilter::AsOfDate => $criteria->asOfDate->format('d/m/Y'),
                ReportFilter::GroupBy => $criteria->groupBy === null ? null : ($report->filterOptions($filter)[$criteria->groupBy] ?? null),
                ReportFilter::PaymentMethod => $criteria->paymentMethod === null ? null : ($report->filterOptions($filter)[$criteria->paymentMethod] ?? null),
                ReportFilter::TaxType => $criteria->taxType === null ? null : ($report->filterOptions($filter)[$criteria->taxType] ?? null),
            };

            if ($value !== null) {
                $lines[] = $filter->label().': '.$value;
            }
        }

        if ($report->supportsYearOverYear() && $criteria->compare) {
            $previous = $criteria->range->yearAgo();
            $lines[] = __('Compared with :from to :to', ['from' => $previous->from->format('d/m/Y'), 'to' => $previous->to->format('d/m/Y')]);
        }

        return $lines;
    }
}

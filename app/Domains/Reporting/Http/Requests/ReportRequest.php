<?php

namespace App\Domains\Reporting\Http\Requests;

use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Reports\Contracts\Report;
use App\Domains\Reporting\Reports\ReportRegistry;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates only the filters the requested report declares; any other query parameter is ignored.
 */
class ReportRequest extends FormRequest
{
    public function report(): Report
    {
        return app(ReportRegistry::class)->find((string) $this->route('key')) ?? abort(404);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $report = $this->report();
        $rules = [];

        foreach ($report->filters() as $filter) {
            $rules += match ($filter) {
                ReportFilter::DateRange => [
                    'from' => ['nullable', 'date_format:Y-m-d'],
                    'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
                ],
                ReportFilter::Customer => ['customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')]],
                ReportFilter::Product => ['product_id' => ['nullable', 'integer', Rule::exists('products', 'id')]],
                ReportFilter::Material => ['material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')]],
                ReportFilter::AsOfDate => ['as_of' => ['nullable', 'date_format:Y-m-d']],
                ReportFilter::Status => ['status' => ['nullable', 'string', Rule::in(array_keys($report->filterOptions($filter)))]],
                ReportFilter::GroupBy => ['group_by' => ['nullable', 'string', Rule::in(array_keys($report->filterOptions($filter)))]],
                ReportFilter::PaymentMethod => ['payment_method' => ['nullable', 'string', Rule::in(array_keys($report->filterOptions($filter)))]],
                ReportFilter::TaxType => ['tax_type' => ['nullable', 'string', Rule::in(array_keys($report->filterOptions($filter)))]],
            };
        }

        if ($report->supportsYearOverYear()) {
            $rules['compare'] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    public function criteria(): ReportCriteria
    {
        $validated = $this->validated();
        $report = $this->report();

        if (! isset($validated['group_by']) && in_array(ReportFilter::GroupBy, $report->filters(), true)) {
            $validated['group_by'] = array_key_first($report->filterOptions(ReportFilter::GroupBy));
        }

        return ReportCriteria::fromValidated($validated);
    }

    protected function getRedirectUrl(): string
    {
        return route('reports.show', ['key' => $this->route('key')]);
    }
}

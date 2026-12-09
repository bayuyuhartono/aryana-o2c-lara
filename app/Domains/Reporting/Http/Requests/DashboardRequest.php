<?php

namespace App\Domains\Reporting\Http\Requests;

use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class DashboardRequest extends FormRequest
{
    protected $redirectRoute = 'dashboard';

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'compare' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The selected period. Missing dates default to the month of the end date, ending today.
     */
    public function range(): DateRange
    {
        $from = $this->validated('from');
        $to = $this->validated('to');

        $end = $to ? CarbonImmutable::createFromFormat('Y-m-d', $to)->startOfDay() : CarbonImmutable::today();
        $start = $from ? CarbonImmutable::createFromFormat('Y-m-d', $from)->startOfDay() : $end->startOfMonth();

        return new DateRange($start, $end->max($start));
    }

    public function compareYearOverYear(): bool
    {
        return $this->boolean('compare');
    }
}

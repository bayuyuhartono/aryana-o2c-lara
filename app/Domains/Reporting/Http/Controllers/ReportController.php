<?php

namespace App\Domains\Reporting\Http\Controllers;

use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Http\Requests\ReportRequest;
use App\Domains\Reporting\Reports\ReportRegistry;
use App\Domains\Reporting\Support\PercentChange;
use App\Domains\Reporting\Support\ReportFilterOptions;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * List the available reports, grouped.
     */
    public function index(ReportRegistry $registry): View
    {
        $groups = [];

        foreach (ReportGroup::cases() as $group) {
            $reports = $registry->all()->filter(fn ($report): bool => $report->group() === $group);

            if ($reports->isNotEmpty()) {
                $groups[] = ['group' => $group, 'reports' => $reports];
            }
        }

        return view('reporting.reports.index', ['groups' => $groups]);
    }

    /**
     * Filter form, one page of rows, the total row and, when supported, the year-over-year comparison.
     */
    public function show(ReportRequest $request, ReportFilterOptions $options): View
    {
        $report = $request->report();
        $criteria = $request->criteria();

        $totals = $report->totals($criteria);
        $comparison = null;

        if ($report->supportsYearOverYear() && $criteria->compare && $totals !== []) {
            $previous = $report->totals($criteria->yearAgo());
            $comparison = [];

            foreach ($report->columns() as $column) {
                if ($column->isNumeric() && isset($totals[$column->key])) {
                    $comparison[$column->key] = [
                        'column' => $column,
                        'current' => $totals[$column->key],
                        'previous' => $previous[$column->key] ?? 0,
                        'change' => PercentChange::between($totals[$column->key], $previous[$column->key] ?? 0),
                    ];
                }
            }
        }

        $selects = [];

        foreach ($report->filters() as $filter) {
            $selects[$filter->value] = $options->for($report, $filter);
        }

        return view('reporting.reports.show', [
            'report' => $report,
            'criteria' => $criteria,
            'rows' => $report->paginate($criteria, 50)->withQueryString(),
            'totals' => $totals,
            'summaries' => $report->summaries($criteria),
            'comparison' => $comparison,
            'selects' => $selects,
            'previousRange' => $criteria->range->yearAgo(),
        ]);
    }
}

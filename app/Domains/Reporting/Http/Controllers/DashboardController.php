<?php

namespace App\Domains\Reporting\Http\Controllers;

use App\Domains\Reporting\Actions\CalculateDashboardMetrics;
use App\Domains\Reporting\Http\Requests\DashboardRequest;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show KPI cards and the document pipeline for the selected period, optionally against last year.
     */
    public function __invoke(DashboardRequest $request, CalculateDashboardMetrics $metrics): View
    {
        $range = $request->range();
        $comparison = $request->compareYearOverYear() ? $range->yearAgo() : null;

        $current = $metrics->handle($range);
        $previous = $comparison ? $metrics->handle($comparison) : null;

        return view('reporting.dashboard', [
            'range' => $range,
            'comparisonRange' => $comparison,
            'current' => $current,
            'previous' => $previous,
            'changes' => $previous ? $current->changeAgainst($previous) : null,
        ]);
    }
}

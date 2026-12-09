<?php

namespace App\Domains\Reporting\Http\Controllers;

use App\Domains\Reporting\Exports\ReportExport;
use App\Domains\Reporting\Http\Requests\ReportExportRequest;
use App\Domains\Reporting\Support\ReportFilterOptions;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportExportController extends Controller
{
    /**
     * Download the report as Excel (streamed) or A4 landscape PDF, named {key}_{from}_{to}.
     */
    public function __invoke(ReportExportRequest $request, ReportFilterOptions $options, Excel $excel): BinaryFileResponse|Response
    {
        $report = $request->report();
        $criteria = $request->criteria();
        $summary = $options->summary($report, $criteria);
        $name = $report->key().'_'.$criteria->range->from->toDateString().'_'.$criteria->range->to->toDateString();

        if ($request->string('format')->toString() === 'pdf') {
            return Pdf::loadView('reporting.reports.pdf', [
                'report' => $report,
                'summary' => $summary,
                'rows' => $report->rows($criteria),
                'totals' => $report->totals($criteria),
                'summaries' => $report->summaries($criteria),
            ])->setPaper('a4', 'landscape')->download($name.'.pdf');
        }

        return $excel->download(new ReportExport($report, $criteria, $summary), $name.'.xlsx');
    }
}

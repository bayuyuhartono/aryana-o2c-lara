<?php

namespace App\Domains\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show the dashboard. KPI content is added in phase 9.
     */
    public function __invoke(): View
    {
        return view('reporting.dashboard');
    }
}

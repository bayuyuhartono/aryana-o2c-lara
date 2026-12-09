<?php

namespace App\Domains\Reporting\Http\Controllers;

use App\Domains\Reporting\Support\LandingRoute;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LandingController extends Controller
{
    /**
     * Send the user to the first page they are allowed to read.
     */
    public function __invoke(Request $request, LandingRoute $landing): RedirectResponse|View
    {
        $routeName = $landing->routeNameFor($request->user());

        if ($routeName === null) {
            return view('reporting.no-access');
        }

        return redirect()->route($routeName);
    }
}

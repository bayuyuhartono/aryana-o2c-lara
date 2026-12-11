<?php

namespace App\Domains\Shared\Http\Controllers;

use App\Domains\Shared\Support\UserGuide;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

class UserGuideController extends Controller
{
    /**
     * The user guide, open to every signed-in user whatever their permissions.
     */
    public function __invoke(UserGuide $guide): View
    {
        return view('shared.user-guide.show', $guide->render());
    }
}

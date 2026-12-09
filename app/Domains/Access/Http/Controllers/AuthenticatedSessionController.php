<?php

namespace App\Domains\Access\Http\Controllers;

use App\Domains\Access\Http\Requests\LoginRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login form.
     */
    public function create(): View
    {
        return view('access.login');
    }

    /**
     * Authenticate the user and start a fresh session.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $this->discardUnusableDashboardIntent($request);

        return redirect()->intended(route('home', absolute: false));
    }

    /**
     * Drop a remembered dashboard URL when the user may not open it, so they land on their landing page instead of a 403.
     */
    private function discardUnusableDashboardIntent(Request $request): void
    {
        $intended = $request->session()->get('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;

        if ($path === route('dashboard', absolute: false) && ! $request->user()->can('dashboard.read')) {
            $request->session()->forget('url.intended');
        }
    }

    /**
     * Log the user out and invalidate the session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', __('You have been logged out.'));
    }
}

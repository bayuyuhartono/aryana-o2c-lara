<?php

namespace App\Domains\Access\Http\Controllers;

use App\Domains\Access\Actions\SetUserActive;
use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserActivationController extends Controller
{
    public function __construct(private SetUserActive $setUserActive) {}

    public function activate(Request $request, User $user): RedirectResponse
    {
        try {
            $this->setUserActive->handle($user, true, $request->user());
        } catch (AccessRuleViolation $violation) {
            return back()->with('error', __($violation->getMessage()));
        }

        return back()->with('success', __('User :name has been activated.', ['name' => $user->name]));
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        try {
            $this->setUserActive->handle($user, false, $request->user());
        } catch (AccessRuleViolation $violation) {
            return back()->with('error', __($violation->getMessage()));
        }

        return back()->with('success', __('User :name has been deactivated.', ['name' => $user->name]));
    }
}

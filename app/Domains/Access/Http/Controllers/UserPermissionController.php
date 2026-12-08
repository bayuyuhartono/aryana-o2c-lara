<?php

namespace App\Domains\Access\Http\Controllers;

use App\Domains\Access\Actions\SetUserPermissionOverride;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Http\Requests\UpdateUserPermissionOverridesRequest;
use App\Domains\Access\Models\UserPermissionOverride;
use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UserPermissionController extends Controller
{
    public function edit(Request $request, User $user, PermissionResolver $resolver): View
    {
        $user->load(['roles', 'permissionOverrides.permission']);

        $currentChoices = $user->permissionOverrides
            ->mapWithKeys(fn (UserPermissionOverride $override): array => [$override->permission->name => $override->effect->value])
            ->all();
        $actorPermissions = array_flip($resolver->effectivePermissions($request->user()));

        $permissions = [];

        foreach (PermissionRegistry::all() as $permission) {
            $choice = $currentChoices[$permission] ?? UpdateUserPermissionOverridesRequest::INHERIT;

            $permissions[$permission] = [
                'choice' => $choice,
                'canGrant' => isset($actorPermissions[$permission]) || $choice === OverrideEffect::Grant->value,
                'source' => $resolver->source($user, $permission),
            ];
        }

        return view('access.users.permissions', [
            'user' => $user,
            'matrix' => PermissionRegistry::matrix(),
            'special' => PermissionRegistry::special(),
            'permissions' => $permissions,
        ]);
    }

    public function update(
        UpdateUserPermissionOverridesRequest $request,
        User $user,
        SetUserPermissionOverride $setPermissionOverride,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $user, $setPermissionOverride): void {
            foreach ($request->effects() as $permission => $effect) {
                $setPermissionOverride->handle($user, $permission, $effect);
            }
        });

        return redirect()->route('users.permissions.edit', $user)
            ->with('success', __('Permissions for :name have been saved.', ['name' => $user->name]));
    }
}

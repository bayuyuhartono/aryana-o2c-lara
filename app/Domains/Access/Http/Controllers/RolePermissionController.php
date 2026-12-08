<?php

namespace App\Domains\Access\Http\Controllers;

use App\Domains\Access\Actions\SyncRolePermissions;
use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Http\Requests\UpdateRolePermissionsRequest;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RolePermissionController extends Controller
{
    public function edit(Request $request, Role $role, PermissionResolver $resolver): View
    {
        $isSuperAdminRole = $role->name === DefaultRole::SuperAdmin->value;

        return view('access.roles.permissions', [
            'role' => $role,
            'grantedPermissions' => $role->permissions()->pluck('name')->all(),
            'actorPermissions' => $resolver->effectivePermissions($request->user()),
            'matrix' => PermissionRegistry::matrix(),
            'special' => PermissionRegistry::special(),
            'isSuperAdminRole' => $isSuperAdminRole,
            'actorHoldsRole' => $request->user()->hasRole($role->name),
            'canUpdate' => ! $isSuperAdminRole && $request->user()->can('update', $role),
        ]);
    }

    public function update(
        UpdateRolePermissionsRequest $request,
        Role $role,
        SyncRolePermissions $syncRolePermissions,
    ): RedirectResponse {
        $syncRolePermissions->handle($role, $request->permissionNames());

        return redirect()->route('roles.permissions.edit', $role)
            ->with('success', __('Permissions for the :role role have been saved.', ['role' => $role->label()]));
    }
}

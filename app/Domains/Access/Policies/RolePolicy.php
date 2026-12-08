<?php

namespace App\Domains\Access\Policies;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionResolver;
use App\Models\User;

/**
 * An active Super Admin always passes through Gate::before. The rules below apply to everyone else:
 * nobody may hand out a permission they do not hold themselves.
 */
class RolePolicy
{
    public function __construct(private PermissionResolver $resolver) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('role.read');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('role.read');
    }

    /**
     * The super-admin matrix is not edited through the UI, and nobody may edit the matrix of a role they hold.
     */
    public function update(User $actor, Role $role): bool
    {
        return $actor->can('role.update')
            && $role->name !== DefaultRole::SuperAdmin->value
            && ! $actor->hasRole($role->name);
    }

    /**
     * Give a role to a user: only roles whose permissions the actor effectively holds.
     * In practice the super-admin role can only be given by a Super Admin.
     */
    public function assign(User $actor, Role $role): bool
    {
        if ($role->name === DefaultRole::SuperAdmin->value) {
            return false;
        }

        $missingPermissions = array_diff(
            $role->permissions->pluck('name')->all(),
            $this->resolver->effectivePermissions($actor),
        );

        return $missingPermissions === [];
    }
}

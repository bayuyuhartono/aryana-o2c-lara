<?php

namespace App\Domains\Access\Policies;

use App\Domains\Access\Enums\DefaultRole;
use App\Models\User;

/**
 * User management. An active Super Admin always passes through Gate::before.
 *
 * A non-Super-Admin holding user.update may not touch Super Admin accounts, and may not change
 * their own role, overrides or active status (privilege escalation guard).
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('user.read');
    }

    public function create(User $actor): bool
    {
        return $actor->can('user.create');
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->can('user.update') && ! $this->isSuperAdmin($user);
    }

    /**
     * Change the role, permission overrides or active status.
     */
    public function manageAccess(User $actor, User $user): bool
    {
        return $this->update($actor, $user) && $actor->isNot($user);
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(DefaultRole::SuperAdmin->value);
    }
}

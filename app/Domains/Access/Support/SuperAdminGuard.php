<?php

namespace App\Domains\Access\Support;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Models\User;

/**
 * Guard: at least one active Super Admin must always remain. Call it inside a transaction.
 */
class SuperAdminGuard
{
    /**
     * @throws AccessRuleViolation
     */
    public function ensureNotLastActiveSuperAdmin(User $user): void
    {
        $activeSuperAdminIds = User::query()
            ->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', DefaultRole::SuperAdmin->value))
            ->active()
            ->lockForUpdate()
            ->pluck('id');

        if ($activeSuperAdminIds->count() === 1 && $activeSuperAdminIds->contains($user->getKey())) {
            throw AccessRuleViolation::lastActiveSuperAdmin();
        }
    }
}

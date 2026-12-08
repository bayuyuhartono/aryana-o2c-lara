<?php

namespace App\Domains\Access\Actions;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\AccessAuditLogger;
use App\Domains\Access\Support\SuperAdminGuard;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Assign the user's role (one role per user; the previous role is replaced).
 */
class AssignUserRole
{
    public function __construct(
        private AccessAuditLogger $auditLogger,
        private SuperAdminGuard $superAdminGuard,
    ) {}

    /**
     * @throws AccessRuleViolation when removing the role of the last active Super Admin.
     */
    public function handle(User $user, Role $role): User
    {
        return DB::transaction(function () use ($user, $role): User {
            $oldRoleNames = $user->roles()->pluck('name')->all();

            if ($role->name !== DefaultRole::SuperAdmin->value) {
                $this->superAdminGuard->ensureNotLastActiveSuperAdmin($user);
            }

            if ($oldRoleNames === [$role->name]) {
                return $user;
            }

            $user->syncRoles([$role]);

            $this->auditLogger->record(
                $user,
                'role_updated',
                "Role of {$user->name} changed to {$role->name}",
                ['roles' => $oldRoleNames],
                ['roles' => [$role->name]],
            );

            return $user;
        });
    }
}

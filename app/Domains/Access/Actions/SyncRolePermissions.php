<?php

namespace App\Domains\Access\Actions;

use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\AccessAuditLogger;
use App\Domains\Access\Support\PermissionRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Replace all permissions of a role with the given list and record old/new values in the audit log.
 */
class SyncRolePermissions
{
    public function __construct(private AccessAuditLogger $auditLogger) {}

    /**
     * @param  list<string>  $permissionNames
     *
     * @throws AccessRuleViolation when a permission name is unknown.
     */
    public function handle(Role $role, array $permissionNames): Role
    {
        $permissionNames = array_values(array_unique($permissionNames));

        foreach ($permissionNames as $permissionName) {
            if (! PermissionRegistry::exists($permissionName)) {
                throw AccessRuleViolation::unknownPermission($permissionName);
            }
        }

        sort($permissionNames);

        return DB::transaction(function () use ($role, $permissionNames): Role {
            $oldPermissionNames = $role->permissions()->pluck('name')->sort()->values()->all();

            $role->syncPermissions($permissionNames);

            if ($oldPermissionNames !== $permissionNames) {
                $this->auditLogger->record(
                    $role,
                    'permissions_updated',
                    "Permissions of role {$role->name} changed",
                    ['permissions' => $oldPermissionNames],
                    ['permissions' => $permissionNames],
                );
            }

            return $role;
        });
    }
}

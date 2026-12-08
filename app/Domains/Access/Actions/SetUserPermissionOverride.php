<?php

namespace App\Domains\Access\Actions;

use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Domains\Access\Models\UserPermissionOverride;
use App\Domains\Access\Support\AccessAuditLogger;
use App\Domains\Access\Support\PermissionRegistry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Set one permission override for one user: Grant, Revoke, or null (follow the role).
 */
class SetUserPermissionOverride
{
    public function __construct(private AccessAuditLogger $auditLogger) {}

    /**
     * @throws AccessRuleViolation when the permission name is unknown.
     */
    public function handle(User $user, string $permission, ?OverrideEffect $effect): void
    {
        if (! PermissionRegistry::exists($permission)) {
            throw AccessRuleViolation::unknownPermission($permission);
        }

        DB::transaction(function () use ($user, $permission, $effect): void {
            $permissionModel = Permission::findByName($permission);

            $existingOverride = UserPermissionOverride::query()
                ->whereBelongsTo($user)
                ->where('permission_id', $permissionModel->getKey())
                ->lockForUpdate()
                ->first();

            $oldEffect = $existingOverride?->effect;

            if ($oldEffect === $effect) {
                return;
            }

            if ($effect === null) {
                $existingOverride->delete();
            } else {
                UserPermissionOverride::query()->updateOrCreate(
                    ['user_id' => $user->getKey(), 'permission_id' => $permissionModel->getKey()],
                    ['effect' => $effect],
                );
            }

            $this->auditLogger->record(
                $user,
                'permission_override_updated',
                "Override {$permission} for {$user->name} changed",
                ['permission_overrides' => [$permission => $oldEffect?->value]],
                ['permission_overrides' => [$permission => $effect?->value]],
            );
        });

        $user->unsetRelation('permissionOverrides');
    }
}

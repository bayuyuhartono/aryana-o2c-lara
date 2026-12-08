<?php

namespace App\Domains\Access\Support;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\OverrideEffect;
use App\Domains\Access\Models\UserPermissionOverride;
use App\Models\User;

/**
 * Resolves a user's effective permission (phase 1 contract):
 * inactive → Super Admin → revoke override → grant override → role permission.
 */
class PermissionResolver
{
    public const string SOURCE_INACTIVE = 'inactive';

    public const string SOURCE_SUPER_ADMIN = 'super_admin';

    public const string SOURCE_REVOKE = 'revoke';

    public const string SOURCE_GRANT = 'grant';

    public const string SOURCE_ROLE = 'role';

    public const string SOURCE_NONE = 'none';

    public function allows(User $user, string $permission): bool
    {
        return in_array(
            $this->source($user, $permission),
            [self::SOURCE_SUPER_ADMIN, self::SOURCE_GRANT, self::SOURCE_ROLE],
            true,
        );
    }

    /**
     * Source of the effective permission: 'inactive'|'super_admin'|'revoke'|'grant'|'role'|'none'.
     */
    public function source(User $user, string $permission): string
    {
        if (! $user->is_active) {
            return self::SOURCE_INACTIVE;
        }

        if ($this->isSuperAdmin($user)) {
            return self::SOURCE_SUPER_ADMIN;
        }

        $override = $user->loadMissing('permissionOverrides.permission')->permissionOverrides
            ->first(fn (UserPermissionOverride $override): bool => $override->permission->name === $permission);

        if ($override !== null) {
            return $override->effect === OverrideEffect::Revoke ? self::SOURCE_REVOKE : self::SOURCE_GRANT;
        }

        if ($user->getPermissionsViaRoles()->contains('name', $permission)) {
            return self::SOURCE_ROLE;
        }

        return self::SOURCE_NONE;
    }

    /**
     * Every permission name the user effectively holds, in PermissionRegistry::all() order.
     *
     * @return list<string>
     */
    public function effectivePermissions(User $user): array
    {
        return array_values(array_filter(
            PermissionRegistry::all(),
            fn (string $permission): bool => $this->allows($user, $permission),
        ));
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(DefaultRole::SuperAdmin->value);
    }
}

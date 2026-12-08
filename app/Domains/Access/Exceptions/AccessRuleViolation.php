<?php

namespace App\Domains\Access\Exceptions;

use DomainException;

/**
 * Access rule violation. Messages are translated when thrown and safe to show as a flash error.
 */
class AccessRuleViolation extends DomainException
{
    public static function cannotDeactivateSelf(): self
    {
        return new self(__('You cannot deactivate your own account.'));
    }

    public static function lastActiveSuperAdmin(): self
    {
        return new self(__('The last active Super Admin cannot be deactivated or lose the Super Admin role.'));
    }

    public static function unknownPermission(string $permission): self
    {
        return new self(__('Unknown permission ":permission".', ['permission' => $permission]));
    }
}

<?php

namespace App\Domains\Access\Actions;

use App\Domains\Access\Exceptions\AccessRuleViolation;
use App\Domains\Access\Support\AccessAuditLogger;
use App\Domains\Access\Support\SuperAdminGuard;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Activate or deactivate a user. It does not end sessions; middleware EnsureUserIsActive does that.
 */
class SetUserActive
{
    public function __construct(
        private AccessAuditLogger $auditLogger,
        private SuperAdminGuard $superAdminGuard,
    ) {}

    /**
     * @throws AccessRuleViolation when deactivating yourself or the last active Super Admin.
     */
    public function handle(User $user, bool $isActive, User $actor): User
    {
        if (! $isActive && $actor->is($user)) {
            throw AccessRuleViolation::cannotDeactivateSelf();
        }

        return DB::transaction(function () use ($user, $isActive, $actor): User {
            if (! $isActive) {
                $this->superAdminGuard->ensureNotLastActiveSuperAdmin($user);
            }

            $wasActive = (bool) $user->is_active;

            if ($wasActive === $isActive) {
                return $user;
            }

            $user->forceFill(['is_active' => $isActive])->save();

            $this->auditLogger->record(
                $user,
                $isActive ? 'activated' : 'deactivated',
                ($isActive ? 'User activated: ' : 'User deactivated: ').$user->name,
                ['is_active' => $wasActive],
                ['is_active' => $isActive],
                $actor,
            );

            return $user;
        });
    }
}

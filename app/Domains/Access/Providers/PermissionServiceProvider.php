<?php

namespace App\Domains\Access\Providers;

use App\Domains\Access\Support\PermissionRegistry;
use App\Domains\Access\Support\PermissionResolver;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Wires PermissionResolver into the Gate so $user->can(), @can, policies and the can: middleware
 * respect the active status, Super Admin and per-user overrides.
 *
 * Spatie's own Gate::before is disabled (config permission.register_permission_check_method = false).
 */
class PermissionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionResolver::class);
    }

    public function boot(): void
    {
        Gate::before(function (mixed $user, string $ability): ?bool {
            if (! $user instanceof User) {
                return null;
            }

            $permissionResolver = $this->app->make(PermissionResolver::class);

            if (PermissionRegistry::exists($ability)) {
                return $permissionResolver->allows($user, $ability);
            }

            if (! $user->is_active) {
                return false;
            }

            if ($permissionResolver->isSuperAdmin($user)) {
                return true;
            }

            return null;
        });
    }
}

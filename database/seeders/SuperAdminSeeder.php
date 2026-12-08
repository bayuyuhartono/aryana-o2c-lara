<?php

namespace Database\Seeders;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Initial Super Admin account. Email/password come from SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD
 * (see config/app.php → super_admin). In production the password must be set through env.
 * The super-admin role is assigned only when the user has no role; a role changed in the UI is kept.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.super_admin.password');

        if (blank($password)) {
            if (app()->isProduction()) {
                throw new RuntimeException('SUPER_ADMIN_PASSWORD must be set in production.');
            }

            $password = config('app.super_admin.fallback_password');
        }

        $superAdmin = User::query()->firstOrNew(['email' => config('app.super_admin.email')]);

        if (! $superAdmin->exists) {
            $superAdmin->fill([
                'name' => config('app.super_admin.name'),
                'password' => $password,
            ])->save();
        }

        if ($superAdmin->roles()->doesntExist()) {
            $superAdminRole = Role::findOrCreate(DefaultRole::SuperAdmin->value, 'web');
            $superAdminRole->update(['display_name' => DefaultRole::SuperAdmin->displayName()]);
            $superAdmin->syncRoles([$superAdminRole]);
        }
    }
}

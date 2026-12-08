<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Akun Super Admin awal. Email/password dari env SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD
 * (lihat config/app.php → super_admin). Di production password wajib diisi lewat env.
 * Role Super Admin dipasang di Fase 1 (RBAC).
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.super_admin.password');

        if (blank($password)) {
            if (app()->isProduction()) {
                throw new RuntimeException('SUPER_ADMIN_PASSWORD wajib diisi di production.');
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
    }
}

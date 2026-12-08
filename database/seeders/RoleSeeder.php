<?php

namespace Database\Seeders;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Access\Enums\PermissionAction;
use App\Domains\Access\Enums\PermissionModule;
use App\Domains\Access\Models\Role;
use App\Domains\Access\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * The five standard roles with their initial permissions (phase 1 contract).
 *
 * Idempotent: existing roles only get their display_name refreshed. Existing role permissions are NOT
 * overwritten, because they may be changed in the UI and this table only holds initial values.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        foreach (DefaultRole::cases() as $defaultRole) {
            $role = Role::findOrCreate($defaultRole->value, 'web');
            $role->update(['display_name' => $defaultRole->displayName()]);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions(self::defaultPermissions($defaultRole));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Initial permissions per role. Super Admin needs none because Gate::before allows everything.
     *
     * @return list<string>
     */
    public static function defaultPermissions(DefaultRole $role): array
    {
        $read = [PermissionAction::Read];
        $allActions = PermissionAction::cases();
        $crud = [PermissionAction::Create, PermissionAction::Read, PermissionAction::Update, PermissionAction::Delete];

        $grants = match ($role) {
            DefaultRole::SuperAdmin => [],
            DefaultRole::Sales => [
                [PermissionModule::Quotation, $allActions],
                [PermissionModule::PurchaseOrder, [PermissionAction::Create, PermissionAction::Read, PermissionAction::Update, PermissionAction::Approve, PermissionAction::Print]],
                [PermissionModule::Customer, [PermissionAction::Create, PermissionAction::Read, PermissionAction::Update]],
                [PermissionModule::Product, $read],
                [PermissionModule::Delivery, $read],
                [PermissionModule::Invoice, $read],
                [PermissionModule::Payment, $read],
                [PermissionModule::Dashboard, $read],
                [PermissionModule::Report, $read],
            ],
            DefaultRole::Ppic => [
                [PermissionModule::Product, $crud],
                [PermissionModule::Material, $crud],
                [PermissionModule::PurchaseOrder, [PermissionAction::Read, PermissionAction::Update]],
                [PermissionModule::Delivery, $allActions],
                [PermissionModule::Customer, $read],
                [PermissionModule::Quotation, $read],
                [PermissionModule::Dashboard, $read],
                [PermissionModule::Report, $read],
            ],
            DefaultRole::Finance => [
                [PermissionModule::Invoice, $allActions],
                [PermissionModule::Payment, $allActions],
                [PermissionModule::Delivery, $read],
                [PermissionModule::PurchaseOrder, $read],
                [PermissionModule::Customer, $read],
                [PermissionModule::Quotation, $read],
                [PermissionModule::Product, $read],
                [PermissionModule::Material, $read],
                [PermissionModule::Setting, [PermissionAction::Read, PermissionAction::Update]],
                [PermissionModule::Dashboard, $read],
                [PermissionModule::Report, $read],
            ],
            DefaultRole::Management => [
                ...array_map(fn (PermissionModule $module): array => [$module, $read], PermissionModule::cases()),
                [PermissionModule::Report, [PermissionAction::Print]],
            ],
        };

        $permissionNames = [];

        foreach ($grants as [$module, $actions]) {
            foreach ($actions as $action) {
                $permissionNames[] = PermissionRegistry::name($module, $action);
            }
        }

        if ($role === DefaultRole::Ppic) {
            $permissionNames[] = PermissionRegistry::MATERIAL_SYNC_MASTER;
        }

        return $permissionNames;
    }
}

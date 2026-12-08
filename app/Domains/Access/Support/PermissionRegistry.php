<?php

namespace App\Domains\Access\Support;

use App\Domains\Access\Enums\PermissionAction;
use App\Domains\Access\Enums\PermissionModule;

/**
 * Official permission names "{module}.{action}" (full matrix) plus special permissions.
 */
final class PermissionRegistry
{
    public const string MATERIAL_SYNC_MASTER = 'material.sync_master';

    /**
     * Special permission names. Kept free of translations so all() works before the app boots
     * (e.g. inside Pest datasets).
     *
     * @var list<string>
     */
    private const array SPECIAL_PERMISSIONS = [self::MATERIAL_SYNC_MASTER];

    /** @var array<string, true>|null */
    private static ?array $lookup = null;

    public static function name(PermissionModule $module, PermissionAction $action): string
    {
        return $module->value.'.'.$action->value;
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $names = [];

        foreach (self::matrix() as $actions) {
            array_push($names, ...array_values($actions));
        }

        return [...$names, ...self::SPECIAL_PERMISSIONS];
    }

    public static function exists(string $permission): bool
    {
        self::$lookup ??= array_fill_keys(self::all(), true);

        return isset(self::$lookup[$permission]);
    }

    /**
     * @return array<string, array<string, string>> [module => [action => permission name]]
     */
    public static function matrix(): array
    {
        $matrix = [];

        foreach (PermissionModule::cases() as $module) {
            foreach (PermissionAction::cases() as $action) {
                $matrix[$module->value][$action->value] = self::name($module, $action);
            }
        }

        return $matrix;
    }

    /**
     * @return array<string, string> [permission name => label]
     */
    public static function special(): array
    {
        return [
            self::MATERIAL_SYNC_MASTER => __('Materials: Sync to Master Data'),
        ];
    }

    /**
     * Translated display label built from the enum labels, e.g. "Customers: Create" in English.
     * Unknown names are returned unchanged.
     */
    public static function label(string $permission): string
    {
        if (in_array($permission, self::SPECIAL_PERMISSIONS, true)) {
            return self::special()[$permission];
        }

        [$moduleValue, $actionValue] = array_pad(explode('.', $permission, 2), 2, null);
        $module = PermissionModule::tryFrom((string) $moduleValue);
        $action = PermissionAction::tryFrom((string) $actionValue);

        if ($module === null || $action === null) {
            return $permission;
        }

        return $module->label().': '.$action->label();
    }
}

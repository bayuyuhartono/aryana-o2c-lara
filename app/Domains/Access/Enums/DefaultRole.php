<?php

namespace App\Domains\Access\Enums;

/**
 * Slugs of the five standard roles (roles.name). The display name is stored in roles.display_name
 * as English source text and translated by Role::label().
 */
enum DefaultRole: string
{
    case SuperAdmin = 'super-admin';
    case Sales = 'sales';
    case Ppic = 'ppic';
    case Finance = 'finance';
    case Management = 'management';

    /**
     * Untranslated English display name, stored in roles.display_name by the seeder.
     */
    public function displayName(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin / IT',
            self::Sales => 'Sales / Sales Admin',
            self::Ppic => 'Production / PPIC & Warehouse',
            self::Finance => 'Finance / Accounting',
            self::Management => 'Management / Director',
        };
    }

    public function label(): string
    {
        return __($this->displayName());
    }
}

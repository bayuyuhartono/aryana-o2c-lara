<?php

namespace App\Domains\Access\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie role with a display name (display_name). name stays the slug, e.g. "super-admin".
 *
 * @property string $name
 * @property string|null $display_name
 */
class Role extends SpatieRole
{
    /**
     * Translated display name; falls back to the slug.
     */
    public function label(): string
    {
        return __($this->display_name ?? $this->name);
    }
}

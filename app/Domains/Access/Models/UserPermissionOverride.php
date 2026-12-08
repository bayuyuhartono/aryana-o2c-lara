<?php

namespace App\Domains\Access\Models;

use App\Domains\Access\Enums\OverrideEffect;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Permission;

/**
 * Per-user permission override: grant or revoke. No row means the role decides.
 * Change it only through SetUserPermissionOverride so the audit log is written.
 *
 * @property int $user_id
 * @property int $permission_id
 * @property OverrideEffect $effect
 */
#[Fillable(['user_id', 'permission_id', 'effect'])]
class UserPermissionOverride extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effect' => OverrideEffect::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Permission, $this>
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}

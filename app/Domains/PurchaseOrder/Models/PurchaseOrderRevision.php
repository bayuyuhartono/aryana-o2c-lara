<?php

namespace App\Domains\PurchaseOrder\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A superseded version of an order. Read only.
 *
 * @property int $revision
 * @property array<string, mixed> $snapshot
 * @property string $reason
 * @property Carbon $revised_at
 */
#[Fillable(['revision', 'snapshot', 'reason', 'revised_by', 'revised_at'])]
class PurchaseOrderRevision extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'snapshot' => 'array',
            'revised_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revised_by');
    }
}

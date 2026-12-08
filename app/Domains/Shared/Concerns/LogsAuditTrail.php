<?php

namespace App\Domains\Shared\Concerns;

use App\Domains\Shared\Support\AuditLog;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Standard O2C audit trail (PRD §6): records old/new values of changed fillable attributes,
 * the acting user (causer, from auth) and the time (created_at) in the "audit" log.
 *
 * Values are stored in activity_log.attribute_changes: ['old' => [...], 'attributes' => [...]].
 * Models may override auditLogOptions() to choose the logged attributes.
 */
trait LogsAuditTrail
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->auditLogOptions();
    }

    protected function auditLogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(AuditLog::NAME)
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

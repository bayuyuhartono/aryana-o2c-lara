<?php

namespace App\Domains\Shared\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Audit trail standar O2C (PRD §6): mencatat old/new value atribut fillable yang berubah,
 * user pelaku (causer, dari auth), dan waktu (created_at), di log "audit".
 *
 * Nilai tersimpan di activity_log.attribute_changes: ['old' => [...], 'attributes' => [...]].
 * Model boleh override auditLogOptions() untuk menyesuaikan atribut yang dicatat.
 */
trait LogsAuditTrail
{
    use LogsActivity;

    public const string AUDIT_LOG_NAME = 'audit';

    public function getActivitylogOptions(): LogOptions
    {
        return $this->auditLogOptions();
    }

    protected function auditLogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(self::AUDIT_LOG_NAME)
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

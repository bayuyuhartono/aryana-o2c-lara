<?php

namespace App\Domains\Shared\Support;

/**
 * Activity log name for the audit trail (PRD §6). Used by LogsAuditTrail and manual logging.
 */
final class AuditLog
{
    public const string NAME = 'audit';
}

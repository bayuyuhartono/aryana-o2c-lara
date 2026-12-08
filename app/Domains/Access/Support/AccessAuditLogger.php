<?php

namespace App\Domains\Access\Support;

use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes access changes to the "audit" log in the same shape as LogsAuditTrail:
 * attribute_changes = ['old' => [...], 'attributes' => [...]]. The causer defaults to the logged-in user.
 */
class AccessAuditLogger
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(Model $subject, string $event, string $description, array $old, array $new, ?User $causer = null): void
    {
        $logger = activity(AuditLog::NAME)
            ->performedOn($subject)
            ->event($event)
            ->withChanges(['old' => $old, 'attributes' => $new]);

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        $logger->log($description);
    }
}

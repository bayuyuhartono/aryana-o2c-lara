<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Helpers for the audit matrix (docs/qa/fase-11-matriks-audit.md).
 */

/**
 * The newest audit entry of a subject for an event.
 */
function auditEntry(Model $subject, string $event): Activity
{
    return Activity::query()->inLog('audit')->forSubject($subject)->forEvent($event)->latest('id')->firstOrFail();
}

/**
 * An audit entry must name the acting user, carry a timestamp, and hold the given old and new values (subset match).
 *
 * @param  array<string, mixed>  $old
 * @param  array<string, mixed>  $new
 */
function expectAuditTrail(Activity $activity, ?User $causer, array $old, array $new): void
{
    expect($activity->causer?->is($causer))->toBeTrue('causer')
        ->and($activity->created_at)->not->toBeNull()
        ->and($activity->created_at->diffInSeconds(now(), true))->toBeLessThan(5)
        ->and($activity->attribute_changes['old'])->toMatchArray($old)
        ->and($activity->attribute_changes['attributes'])->toMatchArray($new);
}

<?php

namespace App\Domains\Quotation\Actions;

use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The single path for status changes: locks the row, checks the transition, saves and writes one
 * audit entry (event = new status) with the old and new values.
 */
class TransitionQuotation
{
    /**
     * @param  Closure(Quotation): void  $prepare  Runs on the locked quotation after the transition check.
     *
     * @throws InvalidStatusTransition
     */
    public function handle(Quotation $quotation, QuotationStatus $next, Closure $prepare, ?User $actor = null): Quotation
    {
        return DB::transaction(function () use ($quotation, $next, $prepare, $actor): Quotation {
            $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());
            $previous = $locked->status;

            if (! $previous->canTransitionTo($next)) {
                throw InvalidStatusTransition::between($previous, $next);
            }

            $prepare($locked);
            $locked->forceFill(['status' => $next]);

            $changed = array_keys($locked->getDirty());
            $old = array_intersect_key($locked->getOriginal(), array_flip($changed));
            $locked->saveQuietly();

            $logger = activity(AuditLog::NAME)
                ->performedOn($locked)
                ->event($next->value)
                ->withChanges([
                    'old' => collect($old)->map(fn (mixed $value): mixed => $value instanceof QuotationStatus ? $value->value : $value)->all(),
                    'attributes' => collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getAttributes()[$key]])->all(),
                ]);

            if ($actor !== null) {
                $logger->causedBy($actor);
            }

            $logger->log('Quotation '.($locked->number ?? "#{$locked->id}")." {$next->value}");

            return $locked;
        });
    }
}

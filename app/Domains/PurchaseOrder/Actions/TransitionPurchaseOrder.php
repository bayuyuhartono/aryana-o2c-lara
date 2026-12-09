<?php

namespace App\Domains\PurchaseOrder\Actions;

use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The single path for status changes: locks the row, checks the transition, saves and audits.
 */
class TransitionPurchaseOrder
{
    /**
     * @param  Closure(PurchaseOrder): void  $prepare  Runs on the locked order after the transition check.
     * @param  Closure(PurchaseOrder): void|null  $after  Runs after the status is saved, same transaction.
     *
     * @throws InvalidStatusTransition
     */
    public function handle(PurchaseOrder $purchaseOrder, PurchaseOrderStatus $next, Closure $prepare, User $actor, ?Closure $after = null): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $next, $prepare, $actor, $after): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->getKey());
            $previous = $locked->status;

            if (! $previous->canTransitionTo($next)) {
                throw InvalidStatusTransition::between($previous, $next);
            }

            $prepare($locked);
            $locked->forceFill(['status' => $next]);
            $changed = array_keys($locked->getDirty());
            $old = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getRawOriginal($key)])->all();
            $new = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getAttributes()[$key]])->all();
            $locked->saveQuietly();

            if ($after !== null) {
                $after($locked);
            }

            activity(AuditLog::NAME)
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($next->value)
                ->withChanges(['old' => $old, 'attributes' => $new])
                ->log("Purchase order {$locked->display_number} {$next->value}");

            return $locked;
        });
    }
}

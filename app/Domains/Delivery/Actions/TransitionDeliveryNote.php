<?php

namespace App\Domains\Delivery\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Events\DeliveredQuantitiesChanged;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The single path for issue and void. Lock order is always purchase order first, then the note, so
 * it queues with PO revisions and voids. After the status is saved, the absolute delivered totals
 * are announced inside the same transaction and lock (see DeliveredQuantitiesChanged).
 */
class TransitionDeliveryNote
{
    public function __construct(private CalculateDeliveredQuantities $delivered) {}

    /**
     * @param  Closure(DeliveryNote, PurchaseOrder): void  $prepare  Runs after the transition check, inside both locks.
     *
     * @throws InvalidStatusTransition
     */
    public function handle(DeliveryNote $note, DeliveryNoteStatus $next, Closure $prepare, User $actor): DeliveryNote
    {
        return DB::transaction(function () use ($note, $next, $prepare, $actor): DeliveryNote {
            $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($note->purchase_order_id);
            $locked = DeliveryNote::query()->lockForUpdate()->findOrFail($note->getKey());
            $previous = $locked->status;

            if (! $previous->canTransitionTo($next)) {
                throw InvalidStatusTransition::between($previous, $next);
            }

            $prepare($locked, $purchaseOrder);
            $locked->forceFill(['status' => $next]);
            $changed = array_keys($locked->getDirty());
            $old = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getRawOriginal($key)])->all();
            $new = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getAttributes()[$key]])->all();
            $locked->saveQuietly();

            DeliveredQuantitiesChanged::dispatch($purchaseOrder->id, $this->delivered->delivered($purchaseOrder));

            activity(AuditLog::NAME)
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($next->value)
                ->withChanges(['old' => $old, 'attributes' => $new])
                ->log('Delivery note '.($locked->number ?? "#{$locked->id}")." {$next->value}");

            return $locked;
        });
    }
}

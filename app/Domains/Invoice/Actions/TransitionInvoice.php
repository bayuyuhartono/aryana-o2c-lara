<?php

namespace App\Domains\Invoice\Actions;

use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Events\DeliveryNotesInvoiceStatusChanged;
use App\Domains\Invoice\Events\InvoicedQuantitiesChanged;
use App\Domains\Invoice\Events\OpenInvoiceCountChanged;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The single path for issue and void. Lock order is purchase order, then the delivery notes of the
 * invoice (by id), then the invoice. After the status is saved, the absolute invoiced quantities and
 * the billing status of the delivery notes are announced inside the same transaction and locks.
 */
class TransitionInvoice
{
    public function __construct(private CalculateInvoicedQuantities $invoiced, private CountOpenInvoices $countOpenInvoices) {}

    /**
     * @param  Closure(Invoice, PurchaseOrder, Collection<int, DeliveryNote>): void  $prepare  Runs after the transition check, inside all locks.
     * @param  Closure(Invoice): InvoiceDocumentStatus|null  $finalStatus  Decides the status actually saved once prepare has run (an invoice with nothing to pay is issued straight to Closed).
     *
     * @throws InvalidStatusTransition
     */
    public function handle(Invoice $invoice, InvoiceDocumentStatus $next, DeliveryInvoiceStatus $noteStatus, Closure $prepare, User $actor, ?Closure $finalStatus = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $next, $noteStatus, $prepare, $actor, $finalStatus): Invoice {
            $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($invoice->purchase_order_id);
            $noteIds = DB::table('invoice_delivery_notes')->where('invoice_id', $invoice->getKey())->orderBy('delivery_note_id')->pluck('delivery_note_id');
            $notes = DeliveryNote::query()->whereKey($noteIds)->orderBy('id')->lockForUpdate()->get();
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->getKey());
            $previous = $locked->status;

            if (! $previous->canTransitionTo($next)) {
                throw InvalidStatusTransition::between($previous, $next);
            }

            $prepare($locked, $purchaseOrder, $notes);
            $final = $finalStatus === null ? $next : $finalStatus($locked);
            $locked->forceFill(['status' => $final]);
            $changed = array_keys($locked->getDirty());
            $old = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getRawOriginal($key)])->all();
            $new = collect($changed)->mapWithKeys(fn (string $key): array => [$key => $locked->getAttributes()[$key]])->all();
            $locked->saveQuietly();

            $totals = $this->invoiced->totals($purchaseOrder);
            InvoicedQuantitiesChanged::dispatch($purchaseOrder->id, $this->invoiced->handle($purchaseOrder), $totals['subtotal'], $totals['discount']);
            OpenInvoiceCountChanged::dispatch($purchaseOrder->id, $this->countOpenInvoices->handle($purchaseOrder));
            DeliveryNotesInvoiceStatusChanged::dispatch($notes->mapWithKeys(fn (DeliveryNote $note): array => [$note->id => $noteStatus])->all());

            activity(AuditLog::NAME)
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($final->value)
                ->withChanges(['old' => $old, 'attributes' => $new])
                ->log('Invoice '.($locked->number ?? "#{$locked->id}")." {$final->value}");

            return $locked;
        });
    }
}

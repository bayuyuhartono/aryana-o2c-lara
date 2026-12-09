<?php

namespace App\Domains\Reporting\Reports\R6;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Delivery\Models\DeliveryNoteItem;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * R6: delivery notes that were issued but not invoiced yet (Issued + Uninvoiced), so no delivery is
 * forgotten when billing. The period filters the delivery note date.
 */
final class UninvoicedDeliveryNotesQuery
{
    /**
     * @return QueryBuilder rows with: note_id, note_number, note_date, po_number, po_revision, customer_name, total_quantity
     */
    public function query(?DateRange $period = null, ?int $customerId = null): QueryBuilder
    {
        return $this->base($period, $customerId)
            ->select([
                'delivery_notes.id as note_id',
                'delivery_notes.number as note_number',
                'delivery_notes.document_date as note_date',
                'po.number as po_number',
                'po.revision as po_revision',
                'c.company_name as customer_name',
            ])
            ->selectSub(
                DeliveryNoteItem::query()->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('delivery_note_items.delivery_note_id', 'delivery_notes.id'),
                'total_quantity',
            )
            ->orderBy('delivery_notes.document_date')
            ->orderBy('delivery_notes.id')
            ->toBase();
    }

    /**
     * @return array{notes: int, quantity: int}
     */
    public function totals(?DateRange $period = null, ?int $customerId = null): array
    {
        $noteIds = $this->base($period, $customerId)->select('delivery_notes.id');

        return [
            'notes' => (clone $noteIds)->count(),
            'quantity' => (int) DeliveryNoteItem::query()->whereIn('delivery_note_id', $noteIds->toBase())->sum('quantity'),
        ];
    }

    /**
     * @return array{note_number: string, note_date: string, po_number: string, customer: string, total_quantity: int, age_days: int}
     */
    public function present(object $record, ?CarbonImmutable $today = null): array
    {
        $date = CarbonImmutable::parse($record->note_date)->startOfDay();

        return [
            'note_number' => (string) $record->note_number,
            'note_date' => $date->toDateString(),
            'po_number' => $record->po_revision > 0 ? "{$record->po_number}-REV{$record->po_revision}" : (string) $record->po_number,
            'customer' => $record->customer_name,
            'total_quantity' => (int) $record->total_quantity,
            'age_days' => (int) $date->diffInDays($today ?? CarbonImmutable::today(), true),
        ];
    }

    /**
     * @return Builder<DeliveryNote>
     */
    private function base(?DateRange $period, ?int $customerId): Builder
    {
        return DeliveryNote::query()
            ->join('purchase_orders as po', 'po.id', '=', 'delivery_notes.purchase_order_id')
            ->join('customers as c', 'c.id', '=', 'delivery_notes.customer_id')
            ->where('delivery_notes.status', DeliveryNoteStatus::Issued->value)
            ->where('delivery_notes.invoice_status', InvoiceStatus::Uninvoiced->value)
            ->when($period !== null, fn (Builder $query) => $query->whereBetween('delivery_notes.document_date', $period->bounds()))
            ->when($customerId !== null, fn (Builder $query) => $query->where('delivery_notes.customer_id', $customerId));
    }
}

<?php

namespace App\Domains\Reporting\Actions;

use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Models\PurchaseOrderItem;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Reporting\Data\DashboardSnapshot;
use App\Domains\Reporting\Support\DateRange;
use BackedEnum;
use Carbon\CarbonImmutable;

/**
 * Read-only aggregate queries behind the dashboard. Every KPI is filtered by the document_date of its
 * own document and summed in the database. Five queries per period, regardless of data volume.
 */
class CalculateDashboardMetrics
{
    public function handle(DateRange $range): DashboardSnapshot
    {
        [$from, $to] = $range->bounds();
        $today = CarbonImmutable::today()->toDateString();

        $sentQuotationStatuses = self::values([
            QuotationStatus::Sent, QuotationStatus::Approved, QuotationStatus::Converted,
            QuotationStatus::Rejected, QuotationStatus::Expired,
        ]);
        $quotation = Quotation::query()->toBase()
            ->whereBetween('document_date', [$from, $to])
            ->whereIn('status', $sentQuotationStatuses)
            ->selectRaw('COUNT(*) as document_count, COALESCE(SUM(grand_total), 0) as total')
            ->first();

        $issued = PurchaseOrderStatus::Issued->value;
        $closed = PurchaseOrderStatus::Closed->value;
        $order = PurchaseOrder::query()->toBase()
            ->whereBetween('document_date', [$from, $to])
            ->selectRaw(
                'COALESCE(SUM(status = ?), 0) as active_count,
                COALESCE(SUM(CASE WHEN status = ? THEN grand_total ELSE 0 END), 0) as active_total,
                COALESCE(SUM(status IN (?, ?)), 0) as released_count,
                COALESCE(SUM(status = ?), 0) as closed_count',
                [$issued, $issued, $issued, $closed, $closed],
            )
            ->first();

        $orderTable = (new PurchaseOrder)->getTable();
        $itemTable = (new PurchaseOrderItem)->getTable();
        $items = PurchaseOrderItem::query()->toBase()
            ->join($orderTable, "{$orderTable}.id", '=', "{$itemTable}.purchase_order_id")
            ->whereBetween("{$orderTable}.document_date", [$from, $to])
            ->whereIn("{$orderTable}.status", [$issued, $closed])
            ->selectRaw("COALESCE(SUM({$itemTable}.delivered_quantity), 0) as delivered,
                COALESCE(SUM({$itemTable}.quantity - {$itemTable}.delivered_quantity), 0) as remaining")
            ->first();

        $deliveryNoteCount = DeliveryNote::query()
            ->whereBetween('document_date', [$from, $to])
            ->where('status', DeliveryNoteStatus::Issued)
            ->count();

        $open = self::values([InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid]);
        $openMarks = implode(', ', array_fill(0, count($open), '?'));
        $invoiceStatuses = self::values([
            InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid, InvoiceDocumentStatus::Closed,
        ]);
        $invoice = Invoice::query()->toBase()
            ->whereBetween('document_date', [$from, $to])
            ->whereIn('status', $invoiceStatuses)
            ->selectRaw(
                "COUNT(*) as released_count,
                COALESCE(SUM(status IN ({$openMarks})), 0) as open_count,
                COALESCE(SUM(CASE WHEN status IN ({$openMarks}) THEN amount_due - paid_amount ELSE 0 END), 0) as open_amount,
                COALESCE(SUM(status IN ({$openMarks}) AND due_date < ?), 0) as overdue_count,
                COALESCE(SUM(CASE WHEN status IN ({$openMarks}) AND due_date < ? THEN amount_due - paid_amount ELSE 0 END), 0) as overdue_amount,
                COALESCE(SUM(CASE WHEN status = ? THEN amount_due ELSE 0 END), 0) as paid_revenue",
                [...$open, ...$open, ...$open, $today, ...$open, $today, InvoiceDocumentStatus::Closed->value],
            )
            ->first();

        return new DashboardSnapshot(
            quotationCount: (int) $quotation->document_count,
            quotationTotal: (int) $quotation->total,
            activeOrderCount: (int) $order->active_count,
            activeOrderTotal: (int) $order->active_total,
            deliveredQuantity: (int) $items->delivered,
            remainingQuantity: (int) $items->remaining,
            outstandingInvoiceCount: (int) $invoice->open_count,
            outstandingAmount: (int) $invoice->open_amount,
            overdueInvoiceCount: (int) $invoice->overdue_count,
            overdueAmount: (int) $invoice->overdue_amount,
            paidRevenue: (int) $invoice->paid_revenue,
            pipelineQuotations: (int) $quotation->document_count,
            pipelineOrders: (int) $order->released_count,
            pipelineDeliveryNotes: $deliveryNoteCount,
            pipelineInvoices: (int) $invoice->released_count,
            pipelineClosedOrders: (int) $order->closed_count,
        );
    }

    /**
     * @param  list<BackedEnum>  $cases
     * @return list<int|string>
     */
    private static function values(array $cases): array
    {
        return array_map(fn (BackedEnum $case): int|string => $case->value, $cases);
    }
}

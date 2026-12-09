<?php

namespace App\Domains\Reporting\Data;

/**
 * KPI values and pipeline counts for one period. Money is whole rupiah; counts and quantities are integers.
 */
final readonly class DashboardSnapshot
{
    public function __construct(
        public int $quotationCount,
        public int $quotationTotal,
        public int $activeOrderCount,
        public int $activeOrderTotal,
        public int $deliveredQuantity,
        public int $remainingQuantity,
        public int $outstandingInvoiceCount,
        public int $outstandingAmount,
        public int $overdueInvoiceCount,
        public int $overdueAmount,
        public int $paidRevenue,
        public int $pipelineQuotations,
        public int $pipelineOrders,
        public int $pipelineDeliveryNotes,
        public int $pipelineInvoices,
        public int $pipelineClosedOrders,
    ) {}

    /**
     * Headline numbers that are compared year over year, keyed by KPI.
     *
     * @return array<string, int>
     */
    public function comparableValues(): array
    {
        return [
            'quotation_total' => $this->quotationTotal,
            'active_order_total' => $this->activeOrderTotal,
            'delivered_quantity' => $this->deliveredQuantity,
            'outstanding_amount' => $this->outstandingAmount,
            'paid_revenue' => $this->paidRevenue,
        ];
    }

    /**
     * Percentage change of each comparable KPI against a previous period. Null when the previous value is zero.
     *
     * @return array<string, float|null>
     */
    public function changeAgainst(self $previous): array
    {
        $before = $previous->comparableValues();

        $changes = [];

        foreach ($this->comparableValues() as $key => $value) {
            $changes[$key] = $before[$key] === 0 ? null : round(($value - $before[$key]) / $before[$key] * 100, 1);
        }

        return $changes;
    }
}

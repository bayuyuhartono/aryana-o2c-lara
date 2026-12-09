<?php

namespace App\Domains\Reporting\Reports\R9;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * R9: VAT and income tax art. 23 summary for monthly tax reconciliation. Invoices that are Issued,
 * PartiallyPaid or Closed (not Draft, not Voided), by invoice date. The customer name and NPWP come
 * from the snapshot taken when the invoice was issued; the rates are the invoice's own snapshot.
 */
final class TaxSummaryQuery
{
    /**
     * @return QueryBuilder rows with: invoice_id, invoice_number, invoice_date, customer_name, customer_snapshot, dpp, vat_rate, vat_amount, income_tax23_rate, income_tax23_amount
     */
    public function query(?DateRange $period = null, ?int $customerId = null, TaxFilter $filter = TaxFilter::All): QueryBuilder
    {
        return $this->base($period, $customerId, $filter)
            ->select([
                'invoices.id as invoice_id',
                'invoices.number as invoice_number',
                'invoices.document_date as invoice_date',
                'c.company_name as customer_name',
                'invoices.customer_snapshot',
                'invoices.dpp',
                'invoices.vat_rate',
                'invoices.vat_amount',
                'invoices.income_tax23_rate',
                'invoices.income_tax23_amount',
            ])
            ->orderBy('invoices.document_date')
            ->orderBy('invoices.id')
            ->toBase();
    }

    /**
     * @return array{invoices: int, dpp: int, vat: int, income_tax23: int}
     */
    public function totals(?DateRange $period = null, ?int $customerId = null, TaxFilter $filter = TaxFilter::All): array
    {
        $totals = $this->base($period, $customerId, $filter)
            ->selectRaw('COUNT(*) as invoices, COALESCE(SUM(invoices.dpp), 0) as dpp, COALESCE(SUM(invoices.vat_amount), 0) as vat, COALESCE(SUM(invoices.income_tax23_amount), 0) as income_tax23')
            ->toBase()
            ->first();

        return ['invoices' => (int) $totals->invoices, 'dpp' => (int) $totals->dpp, 'vat' => (int) $totals->vat, 'income_tax23' => (int) $totals->income_tax23];
    }

    /**
     * @return array{invoice_number: string, invoice_date: string, customer: string, npwp: string|null, dpp: int, vat_rate: string|null, vat_amount: int, income_tax23_rate: string|null, income_tax23_amount: int}
     */
    public function present(object $record): array
    {
        $snapshot = $record->customer_snapshot === null ? [] : (array) json_decode($record->customer_snapshot, true);

        return [
            'invoice_number' => (string) $record->invoice_number,
            'invoice_date' => CarbonImmutable::parse($record->invoice_date)->toDateString(),
            'customer' => (string) ($snapshot['company_name'] ?? $record->customer_name),
            'npwp' => $snapshot['npwp'] ?? null,
            'dpp' => (int) $record->dpp,
            'vat_rate' => $record->vat_rate,
            'vat_amount' => (int) $record->vat_amount,
            'income_tax23_rate' => $record->income_tax23_rate,
            'income_tax23_amount' => (int) $record->income_tax23_amount,
        ];
    }

    /**
     * @return Builder<Invoice>
     */
    private function base(?DateRange $period, ?int $customerId, TaxFilter $filter): Builder
    {
        return Invoice::query()
            ->join('customers as c', 'c.id', '=', 'invoices.customer_id')
            ->whereIn('invoices.status', [InvoiceDocumentStatus::Issued->value, InvoiceDocumentStatus::PartiallyPaid->value, InvoiceDocumentStatus::Closed->value])
            ->when($period !== null, fn (Builder $query) => $query->whereBetween('invoices.document_date', $period->bounds()))
            ->when($customerId !== null, fn (Builder $query) => $query->where('invoices.customer_id', $customerId))
            ->when($filter === TaxFilter::WithVat, fn (Builder $query) => $query->whereNotNull('invoices.vat_rate'))
            ->when($filter === TaxFilter::WithIncomeTax23, fn (Builder $query) => $query->whereNotNull('invoices.income_tax23_rate'));
    }
}

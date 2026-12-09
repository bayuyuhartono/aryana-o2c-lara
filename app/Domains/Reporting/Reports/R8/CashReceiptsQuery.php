<?php

namespace App\Domains\Reporting\Reports\R8;

use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * R8: cash receipts and receipts (kwitansi). Verified payments only (voided, pending and rejected
 * ones are not cash), by PAYMENT date, not verification date.
 */
final class CashReceiptsQuery
{
    /**
     * @return QueryBuilder rows with: payment_id, payment_date, receipt_number, invoice_number, customer_name, method, reference, amount
     */
    public function query(?DateRange $period = null, ?int $customerId = null, ?PaymentMethod $method = null): QueryBuilder
    {
        return $this->base($period, $customerId, $method)
            ->select([
                'payments.id as payment_id',
                'payments.payment_date',
                'payments.receipt_number',
                'i.number as invoice_number',
                'c.company_name as customer_name',
                'payments.method',
                'payments.reference',
                'payments.amount',
            ])
            ->orderBy('payments.payment_date')
            ->orderBy('payments.id')
            ->toBase();
    }

    /**
     * @return array{payments: int, amount: int}
     */
    public function totals(?DateRange $period = null, ?int $customerId = null, ?PaymentMethod $method = null): array
    {
        $totals = $this->base($period, $customerId, $method)->selectRaw('COUNT(*) as payments, COALESCE(SUM(payments.amount), 0) as amount')->toBase()->first();

        return ['payments' => (int) $totals->payments, 'amount' => (int) $totals->amount];
    }

    /**
     * Subtotal per payment method (only methods that have receipts).
     *
     * @return array<string, array{payments: int, amount: int}> method value => subtotal
     */
    public function totalsByMethod(?DateRange $period = null, ?int $customerId = null, ?PaymentMethod $method = null): array
    {
        return $this->base($period, $customerId, $method)
            ->selectRaw('payments.method as method, COUNT(*) as payments, SUM(payments.amount) as amount')
            ->groupBy('payments.method')
            ->orderBy('payments.method')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->method => ['payments' => (int) $row->payments, 'amount' => (int) $row->amount]])
            ->all();
    }

    /**
     * @return array{payment_date: string, receipt_number: string, invoice_number: string, customer: string, method: string, reference: string|null, amount: int}
     */
    public function present(object $record): array
    {
        return [
            'payment_date' => CarbonImmutable::parse($record->payment_date)->toDateString(),
            'receipt_number' => (string) $record->receipt_number,
            'invoice_number' => (string) $record->invoice_number,
            'customer' => $record->customer_name,
            'method' => PaymentMethod::from($record->method)->label(),
            'reference' => $record->reference,
            'amount' => (int) $record->amount,
        ];
    }

    /**
     * @return Builder<Payment>
     */
    private function base(?DateRange $period, ?int $customerId, ?PaymentMethod $method): Builder
    {
        return Payment::query()
            ->join('invoices as i', 'i.id', '=', 'payments.invoice_id')
            ->join('customers as c', 'c.id', '=', 'payments.customer_id')
            ->where('payments.status', PaymentStatus::Verified->value)
            ->when($period !== null, fn (Builder $query) => $query->whereBetween('payments.payment_date', $period->bounds()))
            ->when($customerId !== null, fn (Builder $query) => $query->where('payments.customer_id', $customerId))
            ->when($method !== null, fn (Builder $query) => $query->where('payments.method', $method->value));
    }
}

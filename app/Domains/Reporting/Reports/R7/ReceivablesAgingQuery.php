<?php

namespace App\Domains\Reporting\Reports\R7;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * R7: accounts receivable and aging. Invoices that are Issued or PartiallyPaid; remaining =
 * amount_due - paid_amount. The aging bucket follows the due date against the as-of date:
 *
 *   not yet due   due_date >= as_of
 *   1-30 days     as_of - 30 <= due_date < as_of
 *   31-60 days    as_of - 60 <= due_date < as_of - 30
 *   over 60 days  due_date < as_of - 60
 *
 * The bucket borders are bound as dates (no database date functions). NOTE: this uses the payment
 * status as it is NOW; it does not rebuild what was outstanding on an earlier as-of date.
 */
final class ReceivablesAgingQuery
{
    public const array BUCKETS = ['not_due', 'days_1_30', 'days_31_60', 'over_60'];

    /**
     * @return QueryBuilder rows with: as_of, invoice_id, invoice_number, invoice_date, due_date, customer_name, amount_due, paid_amount, remaining, not_due, days_1_30, days_31_60, over_60
     */
    public function query(?CarbonImmutable $asOf = null, ?int $customerId = null, ?DateRange $period = null): QueryBuilder
    {
        $asOf ??= CarbonImmutable::today();

        return $this->base($customerId, $period)
            ->select([
                'invoices.id as invoice_id',
                'invoices.number as invoice_number',
                'invoices.document_date as invoice_date',
                'invoices.due_date',
                'c.company_name as customer_name',
                'invoices.amount_due',
                'invoices.paid_amount',
            ])
            ->selectRaw($this->remaining().' as remaining')
            ->selectRaw('? as as_of', [$asOf->toDateString()])
            ->selectRaw($this->bucketSql('not_due'), $this->bindings('not_due', $asOf))
            ->selectRaw($this->bucketSql('days_1_30'), $this->bindings('days_1_30', $asOf))
            ->selectRaw($this->bucketSql('days_31_60'), $this->bindings('days_31_60', $asOf))
            ->selectRaw($this->bucketSql('over_60'), $this->bindings('over_60', $asOf))
            ->orderBy('invoices.due_date')
            ->orderBy('invoices.id')
            ->toBase();
    }

    /**
     * Total remaining and the total of each bucket.
     *
     * @return array{invoices: int, remaining: int, not_due: int, days_1_30: int, days_31_60: int, over_60: int}
     */
    public function totals(?CarbonImmutable $asOf = null, ?int $customerId = null, ?DateRange $period = null): array
    {
        $asOf ??= CarbonImmutable::today();
        $query = $this->base($customerId, $period)->selectRaw('COUNT(*) as invoices')->selectRaw('SUM('.$this->remaining().') as remaining');

        foreach (self::BUCKETS as $bucket) {
            $query->selectRaw('SUM('.$this->bucketSql($bucket, withAlias: false).') as '.$bucket, $this->bindings($bucket, $asOf));
        }

        $totals = $query->toBase()->first();

        return [
            'invoices' => (int) $totals->invoices,
            'remaining' => (int) $totals->remaining,
            ...array_combine(self::BUCKETS, array_map(fn (string $bucket): int => (int) $totals->{$bucket}, self::BUCKETS)),
        ];
    }

    /**
     * @return array{invoice_number: string, invoice_date: string, due_date: string, customer: string, amount_due: int, paid_amount: int, remaining: int, days_overdue: int, not_due: int, days_1_30: int, days_31_60: int, over_60: int}
     */
    public function present(object $record, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::parse($record->as_of ?? 'today');

        return [
            'invoice_number' => (string) $record->invoice_number,
            'invoice_date' => CarbonImmutable::parse($record->invoice_date)->toDateString(),
            'due_date' => CarbonImmutable::parse($record->due_date)->toDateString(),
            'customer' => $record->customer_name,
            'amount_due' => (int) $record->amount_due,
            'paid_amount' => (int) $record->paid_amount,
            'remaining' => (int) $record->remaining,
            'days_overdue' => max(0, (int) CarbonImmutable::parse($record->due_date)->startOfDay()->diffInDays($asOf->startOfDay(), false)),
            'not_due' => (int) $record->not_due,
            'days_1_30' => (int) $record->days_1_30,
            'days_31_60' => (int) $record->days_31_60,
            'over_60' => (int) $record->over_60,
        ];
    }

    /**
     * @return Builder<Invoice>
     */
    private function base(?int $customerId, ?DateRange $period): Builder
    {
        return Invoice::query()
            ->join('customers as c', 'c.id', '=', 'invoices.customer_id')
            ->whereIn('invoices.status', [InvoiceDocumentStatus::Issued->value, InvoiceDocumentStatus::PartiallyPaid->value])
            ->whereColumn('invoices.amount_due', '>', 'invoices.paid_amount')
            ->when($customerId !== null, fn (Builder $query) => $query->where('invoices.customer_id', $customerId))
            ->when($period !== null, fn (Builder $query) => $query->whereBetween('invoices.document_date', $period->bounds()));
    }

    private function remaining(): string
    {
        return '(invoices.amount_due - invoices.paid_amount)';
    }

    private function bucketSql(string $bucket, bool $withAlias = true): string
    {
        $condition = match ($bucket) {
            'not_due' => 'invoices.due_date >= ?',
            'days_1_30' => 'invoices.due_date < ? AND invoices.due_date >= ?',
            'days_31_60' => 'invoices.due_date < ? AND invoices.due_date >= ?',
            'over_60' => 'invoices.due_date < ?',
        };

        return "CASE WHEN {$condition} THEN {$this->remaining()} ELSE 0 END".($withAlias ? " as {$bucket}" : '');
    }

    /**
     * @return list<string>
     */
    private function bindings(string $bucket, CarbonImmutable $asOf): array
    {
        $day = fn (int $days): string => $asOf->startOfDay()->subDays($days)->toDateString();

        return match ($bucket) {
            'not_due' => [$day(0)],
            'days_1_30' => [$day(0), $day(30)],
            'days_31_60' => [$day(30), $day(60)],
            'over_60' => [$day(60)],
        };
    }
}

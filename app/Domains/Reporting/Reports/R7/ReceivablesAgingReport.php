<?php

namespace App\Domains\Reporting\Reports\R7;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

class ReceivablesAgingReport extends AbstractQueryReport
{
    public function __construct(private readonly ReceivablesAgingQuery $source = new ReceivablesAgingQuery) {}

    public function key(): string
    {
        return 'receivables-aging';
    }

    public function title(): string
    {
        return __('Receivables & Aging');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::DeliveryBilling;
    }

    public function filters(): array
    {
        return [ReportFilter::Customer, ReportFilter::AsOfDate];
    }

    public function note(): string
    {
        return __('Based on the current payment status of each invoice; it does not rebuild what was outstanding on an earlier as-of date.');
    }

    public function columns(): array
    {
        return [
            new ReportColumn('invoice_number', __('Invoice number')),
            new ReportColumn('invoice_date', __('Invoice date'), ColumnType::Date),
            new ReportColumn('due_date', __('Due date'), ColumnType::Date),
            new ReportColumn('customer', __('Customer')),
            new ReportColumn('amount_due', __('Amount due'), ColumnType::Rupiah),
            new ReportColumn('paid_amount', __('Paid'), ColumnType::Rupiah),
            new ReportColumn('remaining', __('Remaining'), ColumnType::Rupiah),
            new ReportColumn('days_overdue', __('Days overdue'), ColumnType::Integer),
            new ReportColumn('not_due', __('Not yet due'), ColumnType::Rupiah),
            new ReportColumn('days_1_30', __('1-30 days'), ColumnType::Rupiah),
            new ReportColumn('days_31_60', __('31-60 days'), ColumnType::Rupiah),
            new ReportColumn('over_60', __('Over 60 days'), ColumnType::Rupiah),
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        $totals = $this->source->totals($criteria->asOfDate, $criteria->customerId);

        return array_diff_key($totals, ['invoices' => true]);
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return $this->source->query($criteria->asOfDate, $criteria->customerId);
    }

    protected function transform(object $row): array
    {
        $values = $this->source->present($row);
        $values['paid_amount'] = $values['paid_amount'] === 0 ? null : $values['paid_amount'];

        return $values;
    }

    public function exportFileName(ReportCriteria $criteria): string
    {
        return $this->key().'_'.$criteria->asOfDate->toDateString();
    }
}

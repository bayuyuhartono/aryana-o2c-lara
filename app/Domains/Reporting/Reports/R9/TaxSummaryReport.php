<?php

namespace App\Domains\Reporting\Reports\R9;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

class TaxSummaryReport extends AbstractQueryReport
{
    public function __construct(private readonly TaxSummaryQuery $source = new TaxSummaryQuery) {}

    public function key(): string
    {
        return 'tax-summary';
    }

    public function title(): string
    {
        return __('VAT & Income Tax 23 Summary');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Tax;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Customer, ReportFilter::TaxType];
    }

    public function filterOptions(ReportFilter $filter): array
    {
        if ($filter !== ReportFilter::TaxType) {
            return [];
        }

        return [
            TaxFilter::All->value => __('All'),
            TaxFilter::WithVat->value => __('With VAT'),
            TaxFilter::WithIncomeTax23->value => __('With income tax 23'),
        ];
    }

    public function supportsYearOverYear(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            new ReportColumn('invoice_number', __('Invoice number')),
            new ReportColumn('invoice_date', __('Invoice date'), ColumnType::Date),
            new ReportColumn('customer', __('Customer')),
            new ReportColumn('npwp', __('NPWP')),
            new ReportColumn('dpp', __('Tax base (DPP)'), ColumnType::Rupiah),
            new ReportColumn('vat_rate', __('VAT rate'), ColumnType::Percent),
            new ReportColumn('vat_amount', __('VAT amount'), ColumnType::Rupiah),
            new ReportColumn('income_tax23_rate', __('Income tax 23 rate'), ColumnType::Percent),
            new ReportColumn('income_tax23_amount', __('Income tax 23 amount'), ColumnType::Rupiah),
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        $totals = $this->source->totals($criteria->range, $criteria->customerId, $this->filter($criteria));

        return ['dpp' => $totals['dpp'], 'vat_amount' => $totals['vat'], 'income_tax23_amount' => $totals['income_tax23']];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return $this->source->query($criteria->range, $criteria->customerId, $this->filter($criteria));
    }

    protected function transform(object $row): array
    {
        $line = $this->source->present($row);

        foreach (['vat_rate', 'income_tax23_rate'] as $rate) {
            $line[$rate] = $line[$rate] === null ? null : (float) $line[$rate];
        }

        return $line;
    }

    private function filter(ReportCriteria $criteria): TaxFilter
    {
        return $criteria->taxType === null ? TaxFilter::All : TaxFilter::from($criteria->taxType);
    }
}

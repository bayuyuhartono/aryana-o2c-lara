<?php

namespace App\Domains\Reporting\Reports\R8;

use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Enums\ReportFilter;
use App\Domains\Reporting\Enums\ReportGroup;
use App\Domains\Reporting\Reports\AbstractQueryReport;
use App\Domains\Reporting\Reports\ReportColumn;
use App\Domains\Reporting\Reports\ReportSummary;
use App\Domains\Reporting\Support\ReportCriteria;
use Illuminate\Database\Query\Builder;

class CashReceiptsReport extends AbstractQueryReport
{
    public function __construct(private readonly CashReceiptsQuery $source = new CashReceiptsQuery) {}

    public function key(): string
    {
        return 'cash-receipts';
    }

    public function title(): string
    {
        return __('Cash Receipts & Receipts');
    }

    public function group(): ReportGroup
    {
        return ReportGroup::DeliveryBilling;
    }

    public function filters(): array
    {
        return [ReportFilter::DateRange, ReportFilter::Customer, ReportFilter::PaymentMethod];
    }

    public function filterOptions(ReportFilter $filter): array
    {
        if ($filter !== ReportFilter::PaymentMethod) {
            return [];
        }

        return collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $method): array => [$method->value => $method->label()])->all();
    }

    public function supportsYearOverYear(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            new ReportColumn('payment_date', __('Payment date'), ColumnType::Date),
            new ReportColumn('receipt_number', __('Receipt number')),
            new ReportColumn('invoice_number', __('Invoice number')),
            new ReportColumn('customer', __('Customer')),
            new ReportColumn('method', __('Payment method')),
            new ReportColumn('reference', __('Reference')),
            new ReportColumn('amount', __('Amount'), ColumnType::Rupiah),
        ];
    }

    public function totals(ReportCriteria $criteria): array
    {
        return ['amount' => $this->source->totals($criteria->range, $criteria->customerId, $this->method($criteria))['amount']];
    }

    public function summaries(ReportCriteria $criteria): array
    {
        $rows = [];

        foreach ($this->source->totalsByMethod($criteria->range, $criteria->customerId, $this->method($criteria)) as $method => $subtotal) {
            $rows[PaymentMethod::from($method)->label()] = $subtotal['amount'];
        }

        return $rows === [] ? [] : [new ReportSummary(__('Per payment method'), $rows)];
    }

    protected function query(ReportCriteria $criteria): Builder
    {
        return $this->source->query($criteria->range, $criteria->customerId, $this->method($criteria));
    }

    protected function transform(object $row): array
    {
        return $this->source->present($row);
    }

    private function method(ReportCriteria $criteria): ?PaymentMethod
    {
        return $criteria->paymentMethod === null ? null : PaymentMethod::from($criteria->paymentMethod);
    }
}

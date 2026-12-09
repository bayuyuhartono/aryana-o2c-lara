<?php

namespace App\Domains\Reporting\Enums;

/**
 * Filters a report can use. A report lists only the ones it supports; the rest are ignored.
 * Select-style filters (Status, GroupBy, PaymentMethod, TaxType) get their choices from Report::filterOptions().
 */
enum ReportFilter: string
{
    case DateRange = 'date_range';
    case Customer = 'customer';
    case Product = 'product';
    case Material = 'material';
    case Status = 'status';
    case AsOfDate = 'as_of_date';
    case GroupBy = 'group_by';
    case PaymentMethod = 'payment_method';
    case TaxType = 'tax_type';

    public function label(): string
    {
        return match ($this) {
            self::DateRange => __('Period'),
            self::Customer => __('Customer'),
            self::Product => __('Product'),
            self::Material => __('Material'),
            self::Status => __('Status'),
            self::AsOfDate => __('As of date'),
            self::GroupBy => __('Group by'),
            self::PaymentMethod => __('Payment method'),
            self::TaxType => __('Tax type'),
        };
    }

    public function isSelectFromOptions(): bool
    {
        return in_array($this, [self::Status, self::GroupBy, self::PaymentMethod, self::TaxType], true);
    }
}

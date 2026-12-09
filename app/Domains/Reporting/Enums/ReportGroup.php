<?php

namespace App\Domains\Reporting\Enums;

enum ReportGroup: string
{
    case Sales = 'sales';
    case ProductionMaterial = 'production_material';
    case DeliveryBilling = 'delivery_billing';
    case Tax = 'tax';

    public function label(): string
    {
        return match ($this) {
            self::Sales => __('Sales'),
            self::ProductionMaterial => __('Production & Material'),
            self::DeliveryBilling => __('Delivery & Billing'),
            self::Tax => __('Tax'),
        };
    }
}

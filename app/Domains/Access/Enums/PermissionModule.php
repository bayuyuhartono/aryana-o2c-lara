<?php

namespace App\Domains\Access\Enums;

enum PermissionModule: string
{
    case User = 'user';
    case Role = 'role';
    case Customer = 'customer';
    case Material = 'material';
    case Product = 'product';
    case Quotation = 'quotation';
    case PurchaseOrder = 'purchase_order';
    case Delivery = 'delivery';
    case Invoice = 'invoice';
    case Payment = 'payment';
    case Report = 'report';
    case Dashboard = 'dashboard';
    case Setting = 'setting';

    public function label(): string
    {
        return match ($this) {
            self::User => __('Users'),
            self::Role => __('Roles'),
            self::Customer => __('Customers'),
            self::Material => __('Materials'),
            self::Product => __('Products'),
            self::Quotation => __('Quotations'),
            self::PurchaseOrder => __('Purchase Orders'),
            self::Delivery => __('Delivery Notes'),
            self::Invoice => __('Invoices'),
            self::Payment => __('Payments'),
            self::Report => __('Reports'),
            self::Dashboard => __('Dashboard'),
            self::Setting => __('Settings'),
        };
    }
}

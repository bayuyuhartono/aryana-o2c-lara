<?php

use App\Domains\Access\AccessServiceProvider;
use App\Domains\Access\Providers\PermissionServiceProvider;
use App\Domains\Customer\CustomerServiceProvider;
use App\Domains\Delivery\DeliveryServiceProvider;
use App\Domains\Invoice\InvoiceServiceProvider;
use App\Domains\Material\MaterialServiceProvider;
use App\Domains\Payment\PaymentServiceProvider;
use App\Domains\Product\ProductServiceProvider;
use App\Domains\PurchaseOrder\PurchaseOrderServiceProvider;
use App\Domains\Quotation\QuotationServiceProvider;
use App\Domains\Reporting\ReportingServiceProvider;
use App\Domains\Shared\SharedServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AccessServiceProvider::class,
    PermissionServiceProvider::class,
    CustomerServiceProvider::class,
    DeliveryServiceProvider::class,
    InvoiceServiceProvider::class,
    MaterialServiceProvider::class,
    PaymentServiceProvider::class,
    ProductServiceProvider::class,
    PurchaseOrderServiceProvider::class,
    QuotationServiceProvider::class,
    ReportingServiceProvider::class,
    SharedServiceProvider::class,
    AppServiceProvider::class,
];

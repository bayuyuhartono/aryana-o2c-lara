<?php

namespace App\Domains\PurchaseOrder;

use App\Domains\Delivery\Events\DeliveredQuantitiesChanged;
use App\Domains\Invoice\Events\InvoicedQuantitiesChanged;
use App\Domains\Invoice\Events\OpenInvoiceCountChanged;
use App\Domains\PurchaseOrder\Listeners\RefreshPurchaseOrderDelivery;
use App\Domains\PurchaseOrder\Listeners\RefreshPurchaseOrderInvoiced;
use App\Domains\PurchaseOrder\Listeners\RefreshPurchaseOrderOpenInvoiceCount;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Policies\PurchaseOrderPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PurchaseOrderServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);

        Event::listen(DeliveredQuantitiesChanged::class, RefreshPurchaseOrderDelivery::class);
        Event::listen(InvoicedQuantitiesChanged::class, RefreshPurchaseOrderInvoiced::class);
        Event::listen(OpenInvoiceCountChanged::class, RefreshPurchaseOrderOpenInvoiceCount::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

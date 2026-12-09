<?php

namespace App\Domains\Invoice;

use App\Domains\Invoice\Listeners\RefreshInvoicePaidAmount;
use App\Domains\Invoice\Listeners\RefreshInvoicePendingPaymentCount;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Invoice\Policies\InvoicePolicy;
use App\Domains\Payment\Events\InvoicePaidAmountChanged;
use App\Domains\Payment\Events\PendingPaymentCountChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class InvoiceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Invoice::class, InvoicePolicy::class);

        Event::listen(InvoicePaidAmountChanged::class, RefreshInvoicePaidAmount::class);
        Event::listen(PendingPaymentCountChanged::class, RefreshInvoicePendingPaymentCount::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

<?php

namespace App\Domains\Payment;

use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Policies\PaymentPolicy;
use App\Domains\Payment\View\Composers\PendingPaymentsComposer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class PaymentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Payment::class, PaymentPolicy::class);

        View::composer('components.ui.sidebar-menu', PendingPaymentsComposer::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

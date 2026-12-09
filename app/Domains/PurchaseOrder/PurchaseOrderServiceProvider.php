<?php

namespace App\Domains\PurchaseOrder;

use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\PurchaseOrder\Policies\PurchaseOrderPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PurchaseOrderServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

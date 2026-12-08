<?php

namespace App\Domains\Product;

use App\Domains\Product\Models\Product;
use App\Domains\Product\Policies\ProductPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ProductServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Gate::policy(Product::class, ProductPolicy::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

<?php

namespace App\Domains\Reporting;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

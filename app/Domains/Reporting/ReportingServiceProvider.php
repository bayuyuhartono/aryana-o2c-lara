<?php

namespace App\Domains\Reporting;

use App\Domains\Reporting\Reports\ReportRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class, fn ($app): ReportRegistry => new ReportRegistry([
            // One report per line, so parallel branches merge cleanly.
        ]));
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

<?php

namespace App\Domains\Reporting;

use App\Domains\Reporting\Reports\R1\SalesConversionReport;
use App\Domains\Reporting\Reports\R3\MaterialRequirementReport;
use App\Domains\Reporting\Reports\R4\PoMarginReport;
use App\Domains\Reporting\Reports\R5\MaterialPriceHistoryReport;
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
            $app->make(SalesConversionReport::class),
            $app->make(MaterialRequirementReport::class),
            $app->make(PoMarginReport::class),
            $app->make(MaterialPriceHistoryReport::class),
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

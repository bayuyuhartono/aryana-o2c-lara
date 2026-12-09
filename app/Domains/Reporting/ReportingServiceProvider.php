<?php

namespace App\Domains\Reporting;

use App\Domains\Reporting\Reports\R1\SalesConversionReport;
use App\Domains\Reporting\Reports\R2\OutstandingPurchaseOrdersReport;
use App\Domains\Reporting\Reports\R3\MaterialRequirementReport;
use App\Domains\Reporting\Reports\R4\PoMarginReport;
use App\Domains\Reporting\Reports\R5\MaterialPriceHistoryReport;
use App\Domains\Reporting\Reports\R6\UninvoicedDeliveryNotesReport;
use App\Domains\Reporting\Reports\R7\ReceivablesAgingReport;
use App\Domains\Reporting\Reports\R8\CashReceiptsReport;
use App\Domains\Reporting\Reports\R9\TaxSummaryReport;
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
            $app->make(OutstandingPurchaseOrdersReport::class),
            $app->make(MaterialRequirementReport::class),
            $app->make(PoMarginReport::class),
            $app->make(MaterialPriceHistoryReport::class),
            $app->make(UninvoicedDeliveryNotesReport::class),
            $app->make(ReceivablesAgingReport::class),
            $app->make(CashReceiptsReport::class),
            $app->make(TaxSummaryReport::class),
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

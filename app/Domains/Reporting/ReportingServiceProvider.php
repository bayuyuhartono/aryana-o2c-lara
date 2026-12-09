<?php

namespace App\Domains\Reporting;

use App\Domains\Reporting\Reports\R2\OutstandingPurchaseOrdersReport;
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
            new OutstandingPurchaseOrdersReport,
            new UninvoicedDeliveryNotesReport,
            new ReceivablesAgingReport,
            new CashReceiptsReport,
            new TaxSummaryReport,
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

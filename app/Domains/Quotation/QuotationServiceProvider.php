<?php

namespace App\Domains\Quotation;

use App\Domains\Quotation\Console\ExpireQuotationsCommand;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Policies\QuotationPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class QuotationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Quotation::class, QuotationPolicy::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->commands([ExpireQuotationsCommand::class]);

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

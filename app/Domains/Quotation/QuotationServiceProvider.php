<?php

namespace App\Domains\Quotation;

use App\Domains\PurchaseOrder\Events\PurchaseOrderLinkedToQuotation;
use App\Domains\PurchaseOrder\Events\PurchaseOrderUnlinkedFromQuotation;
use App\Domains\Quotation\Console\ExpireQuotationsCommand;
use App\Domains\Quotation\Listeners\MarkQuotationConverted;
use App\Domains\Quotation\Listeners\RestoreApprovedQuotation;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Policies\QuotationPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class QuotationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Quotation::class, QuotationPolicy::class);

        Event::listen(PurchaseOrderLinkedToQuotation::class, MarkQuotationConverted::class);
        Event::listen(PurchaseOrderUnlinkedFromQuotation::class, RestoreApprovedQuotation::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->commands([ExpireQuotationsCommand::class]);

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

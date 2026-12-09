<?php

namespace App\Domains\Delivery;

use App\Domains\Delivery\Listeners\RefreshDeliveryNoteInvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Delivery\Policies\DeliveryNotePolicy;
use App\Domains\Invoice\Events\DeliveryNotesInvoiceStatusChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class DeliveryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(DeliveryNote::class, DeliveryNotePolicy::class);

        Event::listen(DeliveryNotesInvoiceStatusChanged::class, RefreshDeliveryNoteInvoiceStatus::class);

        Route::middleware('web')
            ->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

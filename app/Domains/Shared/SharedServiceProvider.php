<?php

namespace App\Domains\Shared;

use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadJsonTranslationsFrom(__DIR__.'/lang');
    }
}

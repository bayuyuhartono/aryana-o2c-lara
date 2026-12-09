<?php

namespace App\Domains\Shared;

use App\Domains\Shared\Console\PreflightCommand;
use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadJsonTranslationsFrom(__DIR__.'/lang');

        if ($this->app->runningInConsole()) {
            $this->commands([PreflightCommand::class]);
        }
    }
}

<?php

namespace App\Domains\Shared;

use App\Domains\Shared\Console\PreflightCommand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Route::middleware('web')->group(__DIR__.'/routes.php');

        $this->loadJsonTranslationsFrom(__DIR__.'/lang');

        if ($this->app->runningInConsole()) {
            $this->commands([PreflightCommand::class]);
        }
    }
}

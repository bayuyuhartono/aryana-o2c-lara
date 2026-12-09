<?php

use App\Domains\Reporting\Http\Controllers\DashboardController;
use App\Domains\Reporting\Http\Controllers\LandingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/', LandingController::class)->name('home');
    Route::get('dashboard', DashboardController::class)->name('dashboard')->can('dashboard.read');
});

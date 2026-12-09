<?php

use App\Domains\Reporting\Http\Controllers\DashboardController;
use App\Domains\Reporting\Http\Controllers\LandingController;
use App\Domains\Reporting\Http\Controllers\ReportController;
use App\Domains\Reporting\Http\Controllers\ReportExportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/', LandingController::class)->name('home');
    Route::get('dashboard', DashboardController::class)->name('dashboard')->can('dashboard.read');

    Route::prefix('reports')->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])->name('reports.index')->can('report.read');
        Route::get('{key}', [ReportController::class, 'show'])->name('reports.show')->can('report.read')->where('key', '[a-z0-9-]+');
        Route::get('{key}/export', ReportExportController::class)->name('reports.export')->can('report.print')->where('key', '[a-z0-9-]+');
    });
});

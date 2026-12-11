<?php

use App\Domains\Shared\Http\Controllers\CompanyLogoController;
use App\Domains\Shared\Http\Controllers\UserGuideController;
use Illuminate\Support\Facades\Route;

Route::get('company-logo', CompanyLogoController::class)->name('company.logo');
Route::get('docs', UserGuideController::class)->middleware('auth')->name('docs');

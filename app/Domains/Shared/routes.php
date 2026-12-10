<?php

use App\Domains\Shared\Http\Controllers\CompanyLogoController;
use Illuminate\Support\Facades\Route;

Route::get('company-logo', CompanyLogoController::class)->name('company.logo');

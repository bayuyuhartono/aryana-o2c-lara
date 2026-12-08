<?php

use Illuminate\Support\Facades\Route;

/*
 * Each domain defines its routes in app/Domains/{Domain}/routes.php,
 * loaded by that domain's service provider.
 */
Route::redirect('/', '/dashboard');

<?php

use Illuminate\Support\Facades\Route;

/*
 * Route tiap domain didefinisikan di app/Domains/{Domain}/routes.php
 * dan di-load oleh service provider domain masing-masing.
 */
Route::redirect('/', '/dashboard');

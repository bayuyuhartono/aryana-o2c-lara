<?php

use App\Domains\Access\AccessServiceProvider;
use App\Domains\Reporting\ReportingServiceProvider;
use App\Domains\Shared\SharedServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AccessServiceProvider::class,
    ReportingServiceProvider::class,
    SharedServiceProvider::class,
    AppServiceProvider::class,
];

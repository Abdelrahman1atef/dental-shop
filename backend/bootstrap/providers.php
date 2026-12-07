<?php

use App\Catalog\CatalogServiceProvider;
use App\Identity\Customer\CustomerIdentityServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CustomerIdentityServiceProvider::class,
    CatalogServiceProvider::class,
];

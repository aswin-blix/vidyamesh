<?php

use App\Platform\Access\AccessServiceProvider;
use App\Platform\Identity\IdentityServiceProvider;
use App\Platform\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    IdentityServiceProvider::class,
    AccessServiceProvider::class,
];

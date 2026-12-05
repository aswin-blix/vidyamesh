<?php

namespace App\Platform\Plans;

use Illuminate\Support\ServiceProvider;

/** Plans, features and what each organization's plan allows (decision 73). */
class PlansServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The catalogue is read from files once per process.
        $this->app->singleton(PlanFeatureRegistry::class);
    }
}

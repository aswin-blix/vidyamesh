<?php

namespace App\Platform\Sequences;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Sequences\Models\NumberSequence;
use Illuminate\Support\ServiceProvider;

/** Modules declare their series with Sequences::define() in their own providers. */
class SequencesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Sequences::class);
    }

    public function boot(): void
    {
        AuditSubjects::register('number_series', NumberSequence::class);
    }
}

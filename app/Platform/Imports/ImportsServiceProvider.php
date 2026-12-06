<?php

namespace App\Platform\Imports;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Imports\Models\ImportBatch;
use Illuminate\Support\ServiceProvider;

/** The import and export engine (decision 84). Modules declare importers with Importers::define(). */
class ImportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Imports::class);
        $this->app->singleton(Exports::class);
    }

    public function boot(): void
    {
        AuditSubjects::register('import_batch', ImportBatch::class);
        FileCategories::define(new FileCategory(Imports::FILES, [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
            'text/csv' => ['csv'],
            'text/plain' => ['csv'],
            'application/csv' => ['csv'],
        ], 5 * 1024 * 1024, 'imports.batch.run'));
    }
}

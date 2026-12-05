<?php

namespace App\Modules\SchoolSetup;

use App\Modules\SchoolSetup\GoLive\LegalEntityReady;
use App\Modules\SchoolSetup\Policies\SchoolPolicy;
use App\Platform\Console\Implementation\GoLiveChecks;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Tenancy\Models\School;
use Illuminate\Support\Facades\Gate;

/** School setup (decision 78): the school's profile and branding, legal entities and bank accounts (decision 79), and later its years and settings. */
class SchoolSetupServiceProvider extends ModuleServiceProvider
{
    /** The logo, letterhead, signature and stamp. */
    public const BRANDING_FILES = 'school.branding';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        FileCategories::define(new FileCategory(self::BRANDING_FILES, ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 2 * 1024 * 1024, 'school.profile.edit', thumbnails: true));
        Gate::policy(School::class, SchoolPolicy::class);
        GoLiveChecks::define('legal_entity_ready', LegalEntityReady::class);
    }
}

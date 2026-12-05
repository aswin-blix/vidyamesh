<?php

namespace App\Modules\SchoolSetup;

use App\Modules\SchoolSetup\Policies\SchoolPolicy;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Tenancy\Models\School;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** School setup (decision 78): the school's profile and branding, and later its entities, years and settings. */
class SchoolSetupServiceProvider extends ServiceProvider
{
    /** The logo, letterhead, signature and stamp. */
    public const BRANDING_FILES = 'school.branding';

    public function boot(): void
    {
        FileCategories::define(new FileCategory(self::BRANDING_FILES, ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 2 * 1024 * 1024, 'school.profile.edit', thumbnails: true));
        Gate::policy(School::class, SchoolPolicy::class);
    }
}

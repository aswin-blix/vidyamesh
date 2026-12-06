<?php

namespace App\Modules\SchoolSetup;

use App\Modules\SchoolSetup\GoLive\LegalEntityReady;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\Room;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Shift;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\SchoolSetup\Policies\SchoolPolicy;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Console\Implementation\GoLiveChecks;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Tenancy\Models\School;
use Illuminate\Support\Facades\Gate;

/** School setup (decision 78): the school's profile and branding, legal entities and bank accounts (decision 79), its academic years (decision 81) and its academic structure (decision 85). */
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
        foreach (['school_class' => SchoolClass::class, 'stream' => Stream::class, 'shift' => Shift::class, 'house' => House::class, 'room' => Room::class, 'section' => Section::class, 'subject' => Subject::class, 'class_subject' => ClassSubject::class, 'batch' => Batch::class, 'calendar_entry' => CalendarEntry::class] as $type => $model) {
            AuditSubjects::register($type, $model);
        }
    }
}

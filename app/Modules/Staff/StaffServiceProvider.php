<?php

namespace App\Modules\Staff;

use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Policies\StaffPolicy;
use App\Modules\Staff\Search\StaffSearch;
use App\Platform\Audit\AuditSubjects;
use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Search\Search;
use App\Platform\Search\SearchSource;
use App\Platform\Sequences\SequenceFormat;
use App\Platform\Sequences\Sequences;
use App\Platform\Sequences\SeriesDefinition;
use Illuminate\Support\Facades\Gate;

/** Staff (decision 100): the staff record, departments and designations, the employee number and the photo. */
class StaffServiceProvider extends ModuleServiceProvider
{
    /** A member of staff's photo, for the record, the directory and ID cards. */
    public const PHOTO_FILES = 'staff.photo';

    /** Employee numbers: plain numbers from 001 that never reset; a school puts its letters before them. */
    public const EMPLOYEE_SERIES = 'employee';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        Gate::policy(Staff::class, StaffPolicy::class);
        FileCategories::define(new FileCategory(self::PHOTO_FILES, ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 2 * 1024 * 1024, 'staff.profile.edit', thumbnails: true));
        Sequences::define(new SeriesDefinition(self::EMPLOYEE_SERIES, 'staff.employee_series', new SequenceFormat('', 3)));
        CustomFields::entity(new CustomFieldEntity('staff', Staff::class, 'staff.title', 'staff.profile.view', 'staff.profile.edit', 'staff.sensitive_field.view'));
        Search::define(new SearchSource('staff', ['staff.profile.view', 'staff.directory.view'], StaffSearch::class, order: 30));
        AuditSubjects::register('staff', Staff::class);
        AuditSubjects::register('department', Department::class);
        AuditSubjects::register('designation', Designation::class);
    }
}

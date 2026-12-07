<?php

namespace App\Modules\Staff;

use App\Modules\Staff\Contracts\TeachingScope;
use App\Modules\Staff\Imports\StaffImporter;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\Models\TeachingAllocation;
use App\Modules\Staff\Policies\StaffDocumentPolicy;
use App\Modules\Staff\Policies\StaffPolicy;
use App\Modules\Staff\Policies\StaffQualificationPolicy;
use App\Modules\Staff\Search\StaffSearch;
use App\Modules\Staff\Support\StaffTeachingScope;
use App\Platform\Audit\AuditSubjects;
use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Imports\ImporterDefinition;
use App\Platform\Imports\Importers;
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

    /** Copies of staff certificates and documents (decision 101). */
    public const DOCUMENT_FILES = 'staff.document';

    /** Employee numbers: plain numbers from 001 that never reset; a school puts its letters before them. */
    public const EMPLOYEE_SERIES = 'employee';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        Gate::policy(Staff::class, StaffPolicy::class);
        Gate::policy(StaffQualification::class, StaffQualificationPolicy::class);
        Gate::policy(StaffDocument::class, StaffDocumentPolicy::class);
        FileCategories::define(new FileCategory(self::DOCUMENT_FILES, ['application/pdf' => ['pdf'], 'image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 5 * 1024 * 1024, 'staff.profile.edit'));
        FileCategories::define(new FileCategory(self::PHOTO_FILES, ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 2 * 1024 * 1024, 'staff.profile.edit', thumbnails: true));
        Sequences::define(new SeriesDefinition(self::EMPLOYEE_SERIES, 'staff.employee_series', new SequenceFormat('', 3)));
        CustomFields::entity(new CustomFieldEntity('staff', Staff::class, 'staff.title', 'staff.profile.view', 'staff.profile.edit', 'staff.sensitive_field.view'));
        // What the signed-in teacher teaches, for Students and Guardians (decision 103). Staff is core: always on.
        $this->contract(TeachingScope::class, StaffTeachingScope::class, whenOff: StaffTeachingScope::class);
        // Staff from a spreadsheet (decision 105).
        Importers::define(new ImporterDefinition('staff', 'staff.import.title', StaffImporter::class, 'staff.profile.create'));
        Search::define(new SearchSource('staff', ['staff.profile.view', 'staff.directory.view'], StaffSearch::class, order: 30));
        AuditSubjects::register('staff', Staff::class);
        AuditSubjects::register('department', Department::class);
        AuditSubjects::register('designation', Designation::class);
        AuditSubjects::register('staff_qualification', StaffQualification::class);
        AuditSubjects::register('staff_document', StaffDocument::class);
        AuditSubjects::register('teaching_allocation', TeachingAllocation::class);
    }
}

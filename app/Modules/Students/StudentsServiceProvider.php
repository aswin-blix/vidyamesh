<?php

namespace App\Modules\Students;

use App\Modules\Students\Approvals\CorrectionHandler;
use App\Modules\Students\Imports\StudentImporter;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentMedical;
use App\Modules\Students\Policies\StudentDocumentPolicy;
use App\Modules\Students\Policies\StudentPolicy;
use App\Modules\Students\Search\StudentSearch;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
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

/** Students (decision 90): the student's profile, admission into a section of a year, the admission number and the photo. */
class StudentsServiceProvider extends ModuleServiceProvider
{
    /** A student's photo, for the profile, ID cards and certificates. */
    public const PHOTO_FILES = 'students.photo';

    /** Copies of a student's certificates (decision 95). */
    public const DOCUMENT_FILES = 'students.document';

    /** The part a school switches on to keep the full Aadhaar number (decision 96; plan_features.php). */
    public const FULL_AADHAAR = 'full_aadhaar';

    /** Corrections to name, date of birth and category, which the Principal approves (decision 98). */
    public const CORRECTION_WORKFLOW = 'students.correction';

    /** Admission numbers: plain numbers from 0001 that never reset. */
    public const ADMISSION_SERIES = 'admission';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(StudentDocument::class, StudentDocumentPolicy::class);
        FileCategories::define(new FileCategory(self::PHOTO_FILES, ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 2 * 1024 * 1024, 'students.profile.edit', thumbnails: true));
        FileCategories::define(new FileCategory(self::DOCUMENT_FILES, ['application/pdf' => ['pdf'], 'image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 5 * 1024 * 1024, 'students.profile.edit'));
        Sequences::define(new SeriesDefinition(self::ADMISSION_SERIES, 'students.admission_series', new SequenceFormat('', 4)));
        CustomFields::entity(new CustomFieldEntity('student', Student::class, 'students.title', 'students.profile.view', 'students.profile.edit', 'students.sensitive_field.view'));
        AuditSubjects::register('student', Student::class);
        AuditSubjects::register('student_enrollment', StudentEnrollment::class);
        AuditSubjects::register('student_medical', StudentMedical::class);
        AuditSubjects::register('student_document', StudentDocument::class);
        // Students with their parents, from a spreadsheet (decision 104).
        Importers::define(new ImporterDefinition('students', 'students.import.title', StudentImporter::class, 'students.profile.create'));
        Search::define(new SearchSource('students', ['students.profile.view', 'students.basic.view'], StudentSearch::class, order: 10));
        Approvals::define(new WorkflowDefinition(self::CORRECTION_WORKFLOW, 'students.correction.workflow', CorrectionHandler::class, [new StepDefinition('principal')]));
    }
}

<?php

namespace App\Modules\Students;

use App\Modules\Students\Approvals\CorrectionHandler;
use App\Modules\Students\Approvals\TcCancellationHandler;
use App\Modules\Students\Approvals\TransferCertificateHandler;
use App\Modules\Students\Imports\StudentImporter;
use App\Modules\Students\Models\PromotionBatch;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentMedical;
use App\Modules\Students\Models\TransferCertificate;
use App\Modules\Students\Policies\StudentDocumentPolicy;
use App\Modules\Students\Policies\StudentPolicy;
use App\Modules\Students\Search\StudentSearch;
use App\Modules\Students\Support\AdmissionRegisterData;
use App\Modules\Students\Support\TcRegisterData;
use App\Modules\Students\Support\TransferCertificateData;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\AuditSubjects;
use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\Documents\DocumentType;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Paper;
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

    /** Transfer certificates (decision 107): asked for by the office, issued once the Principal approves. */
    public const TC_WORKFLOW = 'students.transfer_certificate';

    /** Cancelling an issued TC, which the Principal approves too (document 08, Section 4). */
    public const TC_CANCEL_WORKFLOW = 'students.tc_cancellation';

    /** The TC as a document: its templates in English, Tamil and Hindi, and the PDFs kept. */
    public const TC_DOCUMENT = 'students.transfer_certificate';

    /** TC numbers: TC/0001 onwards, never reset; a school continues its own in Number series. */
    public const TC_SERIES = 'tc';

    /** The Admission and Withdrawal Register, printed for a period from the school's template (decision 109). */
    public const ADMISSION_REGISTER = 'students.admission_register';

    /** The TC register on paper (decision 109). */
    public const TC_REGISTER = 'students.tc_register';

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
        // Transfer certificates (decision 107).
        Sequences::define(new SeriesDefinition(self::TC_SERIES, 'students.tc_series', new SequenceFormat('TC/', 4)));
        DocumentTypes::define(new DocumentType(self::TC_DOCUMENT, 'students.tc.document', TransferCertificateData::fields(), resource_path('documents/transfer_certificate'),
            'students.tc.view', 'students.leaving.manage', keepFile: true, paper: new Paper('A4', 'portrait', 12), cancelledByModule: true));
        Approvals::define(new WorkflowDefinition(self::TC_WORKFLOW, 'students.tc.workflow', TransferCertificateHandler::class, [new StepDefinition('principal')]));
        Approvals::define(new WorkflowDefinition(self::TC_CANCEL_WORKFLOW, 'students.tc.cancel_workflow', TcCancellationHandler::class, [new StepDefinition('principal')]));
        AuditSubjects::register('transfer_certificate', TransferCertificate::class);
        // The registers on paper (decision 109): printouts, never numbered or kept.
        DocumentTypes::define(new DocumentType(self::ADMISSION_REGISTER, 'students.registers.admission_document', AdmissionRegisterData::fields(), resource_path('documents/admission_register'),
            'students.registers.print', 'students.registers.print', keepFile: false, paper: new Paper('A4', 'landscape', 8), printout: true));
        DocumentTypes::define(new DocumentType(self::TC_REGISTER, 'students.registers.tc_document', TcRegisterData::fields(), resource_path('documents/tc_register'),
            'students.registers.print', 'students.registers.print', keepFile: false, paper: new Paper('A4', 'landscape', 10), printout: true));
        // Promotion into the next year (decision 108).
        AuditSubjects::register('promotion_batch', PromotionBatch::class);
    }
}

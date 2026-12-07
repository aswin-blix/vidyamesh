<?php

use App\Modules\Books\BooksServiceProvider;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Guardians\GuardiansServiceProvider;
use App\Modules\SchoolSetup\SchoolSetupServiceProvider;
use App\Modules\Staff\StaffServiceProvider;
use App\Modules\Students\StudentsServiceProvider;
use App\Platform\Access\AccessServiceProvider;
use App\Platform\Approvals\ApprovalsServiceProvider;
use App\Platform\Audit\AuditServiceProvider;
use App\Platform\Console\ConsoleServiceProvider;
use App\Platform\CustomFields\CustomFieldsServiceProvider;
use App\Platform\Documents\DocumentsServiceProvider;
use App\Platform\Files\FilesServiceProvider;
use App\Platform\Identity\IdentityServiceProvider;
use App\Platform\Imports\ImportsServiceProvider;
use App\Platform\Messaging\MessagingServiceProvider;
use App\Platform\Modules\ModulesServiceProvider;
use App\Platform\Plans\PlansServiceProvider;
use App\Platform\Sequences\SequencesServiceProvider;
use App\Platform\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    IdentityServiceProvider::class,
    AccessServiceProvider::class,
    AuditServiceProvider::class,
    SequencesServiceProvider::class,
    ImportsServiceProvider::class,
    FilesServiceProvider::class,
    ApprovalsServiceProvider::class,
    CustomFieldsServiceProvider::class,
    MessagingServiceProvider::class,
    DocumentsServiceProvider::class,
    PlansServiceProvider::class,
    ModulesServiceProvider::class,
    ConsoleServiceProvider::class,
    // Business modules (decision 78).
    SchoolSetupServiceProvider::class,
    StudentsServiceProvider::class,
    GuardiansServiceProvider::class,
    StaffServiceProvider::class,
    BooksServiceProvider::class,
    FeesServiceProvider::class,
];

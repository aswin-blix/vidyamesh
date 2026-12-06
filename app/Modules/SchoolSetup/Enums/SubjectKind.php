<?php

namespace App\Modules\SchoolSetup\Enums;

/** What a subject is, for report cards and grading (decision 85). */
enum SubjectKind: string
{
    case Scholastic = 'scholastic';
    case CoScholastic = 'co_scholastic';
    case Language = 'language';
    case Activity = 'activity';
}

<?php

namespace App\Modules\Staff\Enums;

/**
 * What a staff qualification is (decision 101): a degree or diploma, a teaching eligibility such
 * as B.Ed, D.El.Ed, CTET or TET, or a training attended, with its hours (SPEC 5.2).
 */
enum QualificationKind: string
{
    case Degree = 'degree';
    case TeachingEligibility = 'teaching_eligibility';
    case Training = 'training';
}

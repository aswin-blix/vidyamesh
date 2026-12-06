<?php

namespace App\Modules\SchoolSetup\Enums;

/** The stage of school a class belongs to (decision 85). */
enum ClassStage: string
{
    case PrePrimary = 'pre_primary';
    case Primary = 'primary';
    case Middle = 'middle';
    case Secondary = 'secondary';
    case SeniorSecondary = 'senior_secondary';
}

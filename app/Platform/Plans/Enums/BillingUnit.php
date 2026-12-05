<?php

namespace App\Platform\Plans\Enums;

enum BillingUnit: string
{
    /** The price is per student per year. */
    case PerStudentYear = 'per_student_year';
    /** The price is for the organization per year. */
    case PerYear = 'per_year';
}

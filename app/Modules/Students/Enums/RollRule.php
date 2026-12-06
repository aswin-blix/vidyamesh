<?php

namespace App\Modules\Students\Enums;

/** How a section's roll is numbered (decision 92). */
enum RollRule: string
{
    case Name = 'name';
    case GirlsFirst = 'girls_first';
    case BoysFirst = 'boys_first';
    case AdmissionNo = 'admission_no';
}

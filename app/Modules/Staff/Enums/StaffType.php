<?php

namespace App\Modules\Staff\Enums;

/** Teaching or non-teaching (decision 100). */
enum StaffType: string
{
    case Teaching = 'teaching';
    case NonTeaching = 'non_teaching';
}

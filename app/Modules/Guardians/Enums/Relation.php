<?php

namespace App\Modules\Guardians\Enums;

/** How a guardian is related to the student (decision 94). */
enum Relation: string
{
    case Father = 'father';
    case Mother = 'mother';
    case Guardian = 'guardian';
    case Other = 'other';
}

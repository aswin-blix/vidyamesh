<?php

namespace App\Modules\SchoolSetup\Enums;

/** An academic year moves only forward: planned → active → closed (decision 81). */
enum AcademicYearStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Closed = 'closed';
}

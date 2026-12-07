<?php

namespace App\Modules\Staff\Enums;

/** What a teaching allocation is (decision 102). */
enum AllocationKind: string
{
    case ClassTeacher = 'class_teacher';
    case Subject = 'subject';
    case Batch = 'batch';
}

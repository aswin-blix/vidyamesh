<?php

namespace App\Modules\Students\Enums;

/** What changed in a student's year (decision 92). */
enum EnrollmentEventKind: string
{
    case SectionChange = 'section_change';
    case StreamChange = 'stream_change';
    case RollChange = 'roll_change';
    case HouseChange = 'house_change';
    case SubjectChange = 'subject_change';
    case BatchJoined = 'batch_joined';
    case BatchLeft = 'batch_left';
}

<?php

namespace App\Modules\SchoolSetup\Enums;

/** What a room is used for (decision 85). */
enum RoomKind: string
{
    case Classroom = 'classroom';
    case Lab = 'lab';
    case Hall = 'hall';
}

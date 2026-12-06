<?php

namespace App\Modules\SchoolSetup\Enums;

/**
 * What a calendar entry is (decision 89). A holiday and a closure close the school; a working day
 * opens it on a day it would be off; an event changes nothing about whether the school is open.
 */
enum CalendarEntryKind: string
{
    case Holiday = 'holiday';
    case WorkingDay = 'working_day';
    case Event = 'event';
    // Declared at short notice, such as for heavy rain; it also cancels that day's absence alerts (Phase 2 M4).
    case Closure = 'closure';
}

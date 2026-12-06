<?php

namespace App\Modules\Guardians\Enums;

/** A guardian's annual income, in the bands schools ask for (decision 94). */
enum IncomeBand: string
{
    case Below1L = 'below_1l';
    case From1LTo3L = '1l_3l';
    case From3LTo5L = '3l_5l';
    case From5LTo10L = '5l_10l';
    case Above10L = 'above_10l';
}

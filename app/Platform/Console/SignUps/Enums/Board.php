<?php

namespace App\Platform\Console\SignUps\Enums;

/** The board a school follows, as asked on the sign-up form. */
enum Board: string
{
    case Cbse = 'cbse';
    case Icse = 'icse';
    case State = 'state';
    case Ib = 'ib';
    case Cambridge = 'cambridge';
    case Other = 'other';
}

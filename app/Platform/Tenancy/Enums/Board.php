<?php

namespace App\Platform\Tenancy\Enums;

/** The board a school follows: asked on the sign-up form, kept on the school (decision 78). */
enum Board: string
{
    case Cbse = 'cbse';
    case Icse = 'icse';
    case State = 'state';
    case Ib = 'ib';
    case Cambridge = 'cambridge';
    case Other = 'other';
}

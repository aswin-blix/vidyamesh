<?php

namespace App\Modules\Guardians\Enums;

/** The language a guardian's messages go in (decision 94): the languages the product speaks. */
enum GuardianLanguage: string
{
    case English = 'en';
    case Tamil = 'ta';
    case Hindi = 'hi';
}

<?php

namespace App\Modules\Students\Enums;

enum Religion: string
{
    case Hindu = 'hindu';
    case Muslim = 'muslim';
    case Christian = 'christian';
    case Sikh = 'sikh';
    case Buddhist = 'buddhist';
    case Jain = 'jain';
    case Parsi = 'parsi';
    case Other = 'other';
}

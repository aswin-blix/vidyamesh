<?php

namespace App\Modules\SchoolSetup\Enums;

enum LegalEntityKind: string
{
    case Trust = 'trust';
    case Society = 'society';
    case Company = 'company';
    case Other = 'other';
}

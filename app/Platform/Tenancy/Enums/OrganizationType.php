<?php

namespace App\Platform\Tenancy\Enums;

enum OrganizationType: string
{
    case Trust = 'trust';
    case Society = 'society';
    case Company = 'company';
    case Individual = 'individual';
}

<?php

namespace App\Platform\Tenancy\Enums;

enum ScopeLevel: string
{
    case Platform = 'platform';
    case Organization = 'organization';
    case School = 'school';
}

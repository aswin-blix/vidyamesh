<?php

namespace App\Platform\Tenancy\Enums;

enum DomainKind: string
{
    case Subdomain = 'subdomain';
    case Custom = 'custom';
}

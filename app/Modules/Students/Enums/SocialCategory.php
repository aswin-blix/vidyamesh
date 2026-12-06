<?php

namespace App\Modules\Students\Enums;

/** The social category asked on admission forms and by UDISE+ (decision 90). */
enum SocialCategory: string
{
    case General = 'general';
    case Obc = 'obc';
    case Sc = 'sc';
    case St = 'st';
    case Ews = 'ews';
}

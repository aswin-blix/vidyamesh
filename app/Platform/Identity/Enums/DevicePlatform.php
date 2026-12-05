<?php

namespace App\Platform\Identity\Enums;

enum DevicePlatform: string
{
    case Web = 'web';
    case Android = 'android';
    case Ios = 'ios';
}

<?php

namespace App\Platform\Files\Enums;

/** Until a file is clean, only the person who uploaded it can open it. */
enum ScanStatus: string
{
    case Pending = 'pending';
    case Clean = 'clean';
    case Infected = 'infected';
}

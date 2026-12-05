<?php

namespace App\Platform\Identity\Enums;

/** How a support session ended (decision 76). */
enum ImpersonationEnd: string
{
    // The staff member pressed Exit on the banner.
    case Exit = 'exit';
    case SignOut = 'sign_out';
    // Its time ran out; noticed on the next request, or when the list is read.
    case Expired = 'expired';
    // Ended from the console's list of sessions.
    case Console = 'console';
}

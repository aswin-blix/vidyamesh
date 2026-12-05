<?php

namespace App\Platform\Plans\Enums;

enum FeatureKind: string
{
    /** On or off: a module, a channel, custom domains. */
    case Flag = 'flag';
    /** A number the organization may not go above: schools, storage. */
    case Limit = 'limit';
}

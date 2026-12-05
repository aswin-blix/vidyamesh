<?php

namespace App\Platform\Modules\Enums;

enum ModuleKind: string
{
    /** Always on. Never listed as a switch. */
    case Core = 'core';
    /** Off until the school switches it on, if its plan includes it. */
    case Optional = 'optional';
}

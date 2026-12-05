<?php

namespace App\Platform\Modules\Exceptions;

use RuntimeException;

/** A module could not be switched on or off; `reason` says why and `modules` names the ones in the way. */
final class ModuleSwitchRefused extends RuntimeException
{
    public const NOT_IN_PLAN = 'not_in_plan';

    public const NOT_BUILT = 'not_built';

    public const NEEDS = 'needs';

    public const NEEDED_BY = 'needed_by';

    public const BLOCKED = 'blocked';

    /** @param  list<string>  $modules */
    public function __construct(public readonly string $feature, public readonly string $reason, public readonly array $modules = [])
    {
        parent::__construct("[{$feature}] was not switched: {$reason}".($modules === [] ? '' : ' ('.implode(', ', $modules).')').'.');
    }
}

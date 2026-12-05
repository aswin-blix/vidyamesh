<?php

namespace App\Platform\Modules\Exceptions;

use RuntimeException;

/** Something that belongs to a module was asked for in a school where the module is off (decision 80). */
final class ModuleOff extends RuntimeException
{
    public function __construct(public readonly string $module, string $what)
    {
        parent::__construct("{$what} belongs to the module [{$module}], which is off here.");
    }
}

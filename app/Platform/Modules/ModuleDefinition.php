<?php

namespace App\Platform\Modules;

use App\Platform\Modules\Enums\ModuleKind;

/** One business module, as its `module.php` declares it (decision 80). */
final readonly class ModuleDefinition
{
    /**
     * @param  list<string>  $requires  modules this one cannot be on without
     * @param  list<string>  $worksWith  modules it uses when they are on, and does without when they are off
     * @param  string  $folder  where the module's code lives
     */
    public function __construct(
        public string $key,
        public ModuleKind $kind,
        public array $requires,
        public array $worksWith,
        public string $folder,
    ) {}

    public function isCore(): bool
    {
        return $this->kind === ModuleKind::Core;
    }
}

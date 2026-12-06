<?php

namespace App\Platform\Imports;

use App\Platform\Imports\Contracts\Importer;

/** An importer a module offers (decision 84). */
final readonly class ImporterDefinition
{
    /**
     * @param  string  $label  translation key of what it imports ("Students")
     * @param  class-string<Importer>  $class
     * @param  string  $permission  needed, besides imports.batch.run, to use it
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $class,
        public string $permission,
    ) {}

    public function importer(): Importer
    {
        return app($this->class);
    }
}

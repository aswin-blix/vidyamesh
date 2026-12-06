<?php

namespace App\Platform\Imports;

use App\Platform\Imports\Enums\ColumnType;

/**
 * One column an importer takes (decision 84).
 */
final readonly class ImportColumn
{
    /**
     * @param  string  $label  translation key of the column's name, as the template shows it
     * @param  array<int|string, list<string>>  $options  for choices: stored value => other ways of writing it
     * @param  list<string>  $aliases  other header texts that mean this column
     * @param  list<mixed>  $rules  extra Laravel validation rules on the normalised value
     */
    public function __construct(
        public string $key,
        public string $label,
        public ColumnType $type = ColumnType::Text,
        public bool $required = false,
        public ?string $example = null,
        public array $options = [],
        public array $aliases = [],
        public array $rules = [],
        public int $maxLength = 255,
        public bool $total = false,
        // A choice that takes several values, separated by commas in the file.
        public bool $multiple = false,
    ) {}
}

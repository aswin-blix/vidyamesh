<?php

namespace App\Platform\Documents;

/** One merge field a document type provides, such as `student.full_name`, with a sample value for the editor. */
final readonly class DataField
{
    /** @param string|int|float|bool|list<mixed>|array<string, mixed>|null $sample a list for fields a template loops over */
    public function __construct(
        public string $path,
        public string $label,
        public string|int|float|bool|array|null $sample,
    ) {}
}
